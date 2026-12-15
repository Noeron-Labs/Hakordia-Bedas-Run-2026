<?php

namespace App\Services;

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Encryption\Encrypter;
use Predis\Client;
use Predis\Response\ServerException;
use RuntimeException;
use Throwable;

/** Lightweight admission only; business data and quota remain in PostgreSQL. */
class Admission
{
    public const VISITOR = 'hakordia_queue';

    public const HOLD = 'hakordia_form_pass';

    public const OUTSIDE = 'hakordia_outside';

    public function __construct(public array $settings, private string $key, private ?Client $client = null)
    {
        if ($settings['enabled'] && (strlen($key) < 32 || ! preg_match('/^[a-zA-Z0-9:_-]{1,100}$/D', $settings['prefix'])
            || $settings['limit'] < 1 || $settings['limit'] > 500 || $settings['rate'] < 1 || $settings['rate'] > 8)) {
            throw new RuntimeException('Konfigurasi antrean tidak valid.');
        }
    }

    private function redis(): Client
    {
        return $this->client ??= new Client([
            'scheme' => 'tcp', 'host' => $this->settings['host'], 'port' => $this->settings['port'],
            'password' => $this->settings['password'] ?: null, 'database' => $this->settings['database'],
            'timeout' => 1, 'read_write_timeout' => 2, 'persistent' => true,
            'conn_uid' => 'admission:'.hash('sha256', json_encode($this->settings)),
        ]);
    }

    public function keys(): array
    {
        return array_map(fn ($name) => $this->settings['prefix'].$name, ['active', 'waiting', 'seen', 'sequence', 'next', 'ready', 'bindings', 'positions', 'retained', 'availability', 'capacity', 'cooldowns', 'settling', 'bound_at']);
    }

    public function clock(): int
    {
        [$seconds, $micros] = $this->redis()->time();

        return (int) $seconds * 1000 + (int) floor((int) $micros / 1000);
    }

    public function publishAvailability(array $options, ?array $capacity = null): string
    {
        $states = array_column($options, 'state');
        $state = 'closed';
        foreach (['open', 'held', 'scheduled', 'sold_out', 'unavailable'] as $candidate) {
            if (in_array($candidate, $states, true)) {
                $state = $candidate;
                break;
            }
        }
        $capacity ??= ['remaining' => array_sum(array_column(array_filter($options, fn ($option) => in_array($option['state'], ['open', 'held'], true)), 'available')), 'holds' => [], 'at' => $this->clock()];
        $this->redis()->eval("redis.call('SETEX',KEYS[1],15,ARGV[1]);redis.call('SETEX',KEYS[2],15,ARGV[2]);return 1", 2,
            $this->keys()[9], $this->keys()[10], $state, json_encode($capacity, JSON_THROW_ON_ERROR));

        return $state;
    }

    public function sign(string $value, string $purpose = 'visitor'): string
    {
        return $value.'.'.hash_hmac('sha256', 'admission:'.$purpose.':'.$value, $this->key);
    }

    public function visitor(?string $cookie): ?string
    {
        if (! is_string($cookie) || ! preg_match('/^([a-f0-9]{64})\.([a-f0-9]{64})$/D', $cookie, $parts)) {
            return null;
        }

        return hash_equals($this->sign($parts[1]), $cookie) ? $parts[1] : null;
    }

    public function holdPass(string $id, int $expires): string
    {
        return $this->sign($id.'.'.$expires, 'hold');
    }

    public function hasHoldPass(?string $cookie): bool
    {
        if (! is_string($cookie) || ! preg_match('/^([a-f0-9]{64})\.([0-9]{10})\.([a-f0-9]{64})$/D', $cookie, $parts)) {
            return false;
        }

        return (int) $parts[2] > time() && hash_equals($this->holdPass($parts[1], (int) $parts[2]), $cookie);
    }

    public function legacyHoldCookie(?string $cookie): bool
    {
        try {
            $key = str_starts_with($this->key, 'base64:') ? base64_decode(substr($this->key, 7), true) : $this->key;
            $value = (new Encrypter($key, 'AES-256-CBC'))->decrypt($cookie ?? '', false);

            return CookieValuePrefix::validate('hakordia_active_form', $value, [$key]) === '1';
        } catch (Throwable) {
            return false;
        }
    }

    private function execute(string $action, string $id, array $args = []): array
    {
        if (in_array($action, ['poll', 'resume', 'fill'], true)) {
            $args = [
                $this->settings['limit'], $this->settings['rate'], $this->settings['entry_seconds'] * 1000,
                $this->settings['waiting_seconds'] * 1000, $this->settings['max_waiting'],
                ($this->settings['resume_seconds'] ?? 1800) * 1000, random_int(45000, 60000),
            ];
        }
        $script = file_get_contents(__DIR__.'/../../docker/admission/queue.lua');
        $keys = $this->keys();
        $arguments = [...$keys, $action, $id, ...$args];
        try {
            return $this->redis()->evalsha(sha1($script), count($keys), ...$arguments);
        } catch (ServerException $error) {
            if (! str_starts_with($error->getMessage(), 'NOSCRIPT')) {
                throw $error;
            }

            return $this->redis()->eval($script, count($keys), ...$arguments);
        }
    }

    public function poll(string $id, bool $resume = false): array
    {
        $result = $this->execute($resume ? 'resume' : 'poll', $id);
        [$state, $expiry, $position] = $result;

        return ['state' => $state, 'position' => (int) $position, 'expires_at' => (int) $expiry,
            'retry_after' => $state === 'full' ? max(1, (int) ceil(((int) $expiry - (int) ($result[3] ?? $this->clock())) / 1000)) : 10];
    }

    public function allowed(?string $cookie): bool
    {
        $id = $this->visitor($cookie);

        return $id !== null && $this->execute('authorize', $id)[0] === 'admitted';
    }

    public function fill(): void
    {
        $this->execute('fill', '');
    }

    public function protect(string $id, int $expires, string $reservation): void
    {
        $this->execute('protect', $id, [$expires * 1000, $reservation]);
    }

    public function release(string $id, string $reservation): bool
    {
        return $this->execute('release', $id, [$reservation])[0] === 'released';
    }

    public function prepare(array $holds): bool
    {
        $args = [];
        foreach ($holds as $id => $expires) {
            $args[] = $expires * 1000;
            $args[] = 'hold:'.$id;
        }
        $script = "if redis.call('EXISTS', KEYS[2]) == 1 then return 0 end\nfor i=1,#ARGV,2 do redis.call('ZADD',KEYS[1],ARGV[i],ARGV[i+1]) end\nredis.call('SET', KEYS[2], '1')\nreturn 1";

        return (bool) $this->redis()->eval($script, 2, $this->keys()[0], $this->keys()[5], ...$args);
    }
}
