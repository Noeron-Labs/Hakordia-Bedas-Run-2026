<?php

namespace App\Services;

use RuntimeException;

class SiteAccess
{
    public const COOKIE = 'hakordia_site_access';

    public function __construct(private array $state, private string $key) {}

    public static function path(): string
    {
        return dirname(__DIR__, 2).'/storage/app/private/site-access.json';
    }

    public static function load(string $key): self
    {
        $path = self::path();
        // Persistent control file: deployment/config-cache must not silently reopen the site.
        $state = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : ['enabled' => false];
        if (! is_array($state) || ! is_bool($state['enabled'] ?? null)
            || ($state['enabled'] && (! preg_match('/^[a-f0-9]{64}$/D', $state['token_hash'] ?? '') || $key === ''))) {
            throw new RuntimeException('Konfigurasi akses terbatas tidak valid.');
        }

        return new self($state, $key);
    }

    public function enabled(): bool
    {
        return $this->state['enabled'];
    }

    public function unlocks(string $method, string $uri): bool
    {
        return $this->enabled() && $method === 'GET'
            && preg_match('#^/akses-khusus/([a-f0-9]{64})$#D', parse_url($uri, PHP_URL_PATH) ?: '', $match)
            && hash_equals($this->state['token_hash'], hash('sha256', $match[1]));
    }

    public function cookie(int $expires): string
    {
        return $expires.'.'.hash_hmac('sha256', 'site-access:'.$this->state['token_hash'].':'.$expires, $this->key);
    }

    public function allows(string $method, string $uri, array $cookies): bool
    {
        if (! $this->enabled()) {
            return true;
        }
        $cookie = $cookies[self::COOKIE] ?? '';
        if (is_string($cookie) && preg_match('/^(\d{10})\.[a-f0-9]{64}$/D', $cookie, $parts)
            && (int) $parts[1] > time() && (int) $parts[1] <= time() + 604800
            && hash_equals($this->cookie((int) $parts[1]), $cookie)) {
            return true;
        }
        $path = parse_url($uri, PHP_URL_PATH) ?: '';
        // Existing staff auth, bearer links and owned submissions keep their original checks.
        if (preg_match('#^/(up|masuk|keluar|akun|panel)$|^/(admin|petugas)(/|$)#D', $path)
            || ($method === 'GET' && preg_match('#^/(undangan/[a-f0-9]{64}|tiket/[a-f0-9]{64}(/(qr|gambar|unduh))?|pendaftaran/[a-f0-9-]{36}|display/[a-f0-9]{64}(/state)?)$#D', $path))
            || in_array($path, ['/daftar-undangan', '/reservasi-undangan', '/instansi'], true)
            || ($method === 'GET' && str_starts_with($path, '/wilayah/'))
            || (in_array($method, ['POST', 'DELETE'], true) && preg_match('#^/reservasi/[a-f0-9-]{36}(/konfirmasi)?$#D', $path))) {
            return true;
        }
        if ($method === 'GET' && $path === '/daftar') {
            $admission = new Admission(['enabled' => false], $this->key);

            return $admission->hasHoldPass($cookies[Admission::HOLD] ?? null)
                || $admission->legacyHoldCookie($cookies['hakordia_active_form'] ?? null);
        }

        return false;
    }
}
