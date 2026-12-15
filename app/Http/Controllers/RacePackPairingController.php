<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\Operations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class RacePackPairingController extends Controller
{
    private const CODE_SECONDS = 300;

    private const PAIR_SECONDS = 28800;

    public function __construct(private readonly Operations $operations) {}

    public function create(Request $request): array
    {
        $id = (string) Str::uuid();
        $code = (string) random_int(10000000, 99999999);
        $user = $request->user()->id;
        abort_unless(Cache::add("race-pack-code:{$user}:{$code}", $id, self::CODE_SECONDS), 409, 'Kode belum tersedia. Coba buat lagi.');

        $pair = [
            'id' => $id,
            'user' => $user,
            'host' => $this->browser($request),
            'scanner' => null,
            'code' => $code,
            'code_expires' => now()->timestamp + self::CODE_SECONDS,
            'expires' => now()->timestamp + self::PAIR_SECONDS,
            'scan' => null,
        ];
        $this->store($pair);

        return $this->state($pair, 'host');
    }

    public function join(Request $request): array
    {
        $data = $request->validate(['code' => 'required|digits:8']);
        $id = Cache::get("race-pack-code:{$request->user()->id}:{$data['code']}");
        abort_unless($id, 404, 'Kode pasangan salah atau sudah kedaluwarsa.');

        return $this->change($id, function (array $pair) use ($request) {
            $browser = $this->browser($request);
            abort_if($pair['host'] === $browser, 422, 'Masukkan kode dari browser HP yang berbeda.');
            abort_if($pair['scanner'] !== null && $pair['scanner'] !== $browser, 409, 'Pasangan ini sudah terhubung ke HP lain.');
            $pair['scanner'] = $browser;
            $this->store($pair);

            return $this->state($pair, 'scanner');
        });
    }

    public function show(Request $request, string $pair): array
    {
        $state = $this->find($pair);

        return $this->state($state, $this->role($request, $state), $request->query('seen'));
    }

    public function scan(Request $request, string $pair): array
    {
        $data = $request->validate(['token' => 'required|string|size:64', 'after' => 'present|nullable|uuid']);

        return $this->change($pair, function (array $state) use ($request, $data) {
            abort_unless($this->role($request, $state) === 'scanner', 403, 'Pemindaian dilakukan dari HP yang terhubung.');
            abort_if(($state['scan']['status'] ?? null) === 'waiting', 409, 'Laptop masih memeriksa tiket sebelumnya.');
            abort_unless(($state['scan']['id'] ?? null) === $data['after'], 409, 'Status pasangan telah berubah. Tunggu sampai siap, lalu pindai lagi.');
            $ticket = $this->operations->ticket($data['token']);
            $state['scan'] = ['id' => (string) Str::uuid(), 'ticket' => $ticket->id, 'status' => 'waiting'];
            $this->store($state);

            return $this->state($state, 'scanner');
        });
    }

    public function confirm(Request $request, string $pair): array
    {
        $data = $request->validate(['scan_id' => 'required|uuid', 'confirmed' => 'required|accepted']);

        return $this->change($pair, function (array $state) use ($request, $data) {
            $scan = $this->hostScan($request, $state, $data['scan_id']);
            if ($scan['status'] === 'waiting') {
                $this->operations->collectTicket($scan['ticket'], $request->user()->id, $request->only(
                    'collection_method', 'representative_name', 'representative_whatsapp', 'representative_note'
                ));
                $state['scan']['status'] = 'confirmed';
                $this->store($state);
            }

            return $this->state($state, 'host');
        });
    }

    public function skip(Request $request, string $pair): array
    {
        $data = $request->validate(['scan_id' => 'required|uuid']);

        return $this->change($pair, function (array $state) use ($request, $data) {
            $this->hostScan($request, $state, $data['scan_id']);
            abort_unless($state['scan']['status'] === 'waiting', 409, 'Pemindaian ini sudah selesai.');
            $state['scan']['status'] = 'skipped';
            $this->store($state);

            return $this->state($state, 'host');
        });
    }

    public function disconnect(Request $request, string $pair): array
    {
        return $this->change($pair, function (array $state) use ($request) {
            $this->role($request, $state);
            Cache::forget($this->key($state['id']));
            Cache::forget("race-pack-code:{$state['user']}:{$state['code']}");

            return ['message' => 'Pasangan perangkat diputus.'];
        });
    }

    private function hostScan(Request $request, array $pair, string $id): array
    {
        abort_unless($this->role($request, $pair) === 'host', 403, 'Konfirmasi dilakukan dari laptop yang terhubung.');
        abort_unless(($pair['scan']['id'] ?? null) === $id && $pair['scan']['status'] !== 'skipped', 409, 'Pemindaian telah berubah. Periksa data yang tampil sebelum melanjutkan.');

        return $pair['scan'];
    }

    private function role(Request $request, array $pair): string
    {
        abort_unless($request->user()->id === $pair['user'], 404, 'Pasangan perangkat tidak ditemukan.');
        $browser = $this->browser($request);
        abort_unless(in_array($browser, [$pair['host'], $pair['scanner']], true), 404, 'Pasangan perangkat tidak ditemukan.');

        return $browser === $pair['host'] ? 'host' : 'scanner';
    }

    private function state(array $pair, string $role, mixed $seen = null): array
    {
        $scan = $pair['scan'];
        $result = [
            'id' => $pair['id'],
            'role' => $role,
            'connected' => $pair['scanner'] !== null,
            'scan_id' => $scan['id'] ?? null,
            'waiting' => ($scan['status'] ?? null) === 'waiting',
        ];
        if ($role === 'host') {
            if (! $result['connected']) {
                $result['code'] = $pair['code_expires'] > now()->timestamp ? $pair['code'] : null;
            }
            if ($scan && $seen !== $scan['id'].':'.$scan['status']) {
                $ticket = $scan['status'] === 'skipped' ? null : Ticket::whereKey($scan['ticket'])->where('status', 'valid')->first();
                $result['preview'] = $ticket ? $this->operations->preview($ticket) : null;
            }
        }

        return $result;
    }

    private function change(string $id, callable $action): array
    {
        $result = Cache::lock($this->key($id).':lock', 120)->get(fn () => $action($this->find($id)));
        abort_unless(is_array($result), 409, 'Pasangan sedang memproses permintaan. Coba kembali.');

        return $result;
    }

    private function find(string $id): array
    {
        $pair = Cache::get($this->key($id));
        abort_unless($pair, 404, 'Pasangan berakhir. Hubungkan ulang atau gunakan mode langsung.');

        return $pair;
    }

    private function store(array $pair): void
    {
        abort_unless(Cache::put($this->key($pair['id']), $pair, max(1, $pair['expires'] - now()->timestamp)), 503, 'Status pasangan belum tersimpan. Coba kembali.');
    }

    private function key(string $id): string
    {
        return "race-pack-pair:{$id}";
    }

    private function browser(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }
}
