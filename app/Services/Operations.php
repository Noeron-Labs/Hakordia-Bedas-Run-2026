<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Booth;
use App\Models\BoothEntry;
use App\Models\Identity;
use App\Models\Pickup;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Operations
{
    public function ticket(string $token): Ticket
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $token), 404);
        $ticket = Ticket::where('qr_hash', hash('sha256', $token))->firstOrFail();
        abort_unless($ticket->status === 'valid', 422, 'Tiket tidak berlaku.');

        return $ticket;
    }

    public function poster(Ticket $t): array
    {
        $activity = Activity::findOrFail(Allocation::findOrFail($t->allocation_id)->activity_id);

        return ['id' => $t->id, 'name' => $t->name, 'bib' => $t->displayBib(), 'activity_id' => $activity->id, 'activity' => $activity->name];
    }

    public function preview(Ticket $t): array
    {
        $pickup = Pickup::where('ticket_id', $t->id)->whereNull('revoked_at')->first();
        try {
            $nik = Identity::whereKey($t->identity_id)->value('nik');
        } catch (DecryptException) {
            // Data historis yang tidak terbaca tidak menghalangi pengambilan.
            $nik = null;
        }

        return [...$this->poster($t), 'nik' => $nik, 'jersey_size' => $t->jersey_size, 'pickup' => $pickup ? ['collected_at' => $pickup->collected_at->toIso8601String(), 'staff' => User::find($pickup->user_id)?->name, ...$pickup->receiver($t->name, true)] : null];
    }

    public function collect(string $token, int $user, array $input = []): array
    {
        return $this->collectTicket($this->ticket($token)->id, $user, $input);
    }

    public function collectTicket(string $ticket, int $user, array $input = []): array
    {
        return DB::transaction(function () use ($ticket, $user, $input) {
            $t = Ticket::lockForUpdate()->findOrFail($ticket);
            abort_unless($t->status === 'valid', 422, 'Tiket tidak berlaku.');
            $pickup = Pickup::where('ticket_id', $t->id)->first();
            if (! $pickup || $pickup->revoked_at) {
                $input = ['collection_method' => 'self', ...$input];
                if (is_string($input['representative_name'] ?? null)) {
                    $input['representative_name'] = trim(preg_replace('/\s+/u', ' ', $input['representative_name']));
                }
                if (is_string($input['representative_whatsapp'] ?? null)) {
                    $input['representative_whatsapp'] = preg_replace('/[\s().-]+/', '', $input['representative_whatsapp']);
                }
                $data = Validator::make($input, [
                    'collection_method' => ['required', Rule::in(['self', 'representative'])],
                    'representative_name' => 'exclude_unless:collection_method,representative|required|string|min:2|max:150',
                    'representative_whatsapp' => ['exclude_unless:collection_method,representative', 'required', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
                    'representative_note' => 'nullable|string|max:1000',
                ], [
                    'collection_method.required' => 'Pilih metode pengambilan.',
                    'representative_name.string' => 'Nama lengkap wakil harus berupa teks.',
                    'representative_whatsapp.string' => 'Nomor WhatsApp wakil harus berupa teks.',
                    'representative_note.string' => 'Catatan petugas harus berupa teks.',
                    'collection_method.in' => 'Pilih metode pengambilan yang sesuai.',
                    'representative_name.required' => 'Nama lengkap wakil wajib diisi.',
                    'representative_name.min' => 'Nama wakil minimal 2 karakter.',
                    'representative_name.max' => 'Nama wakil maksimal 150 karakter.',
                    'representative_whatsapp.required' => 'Nomor WhatsApp wakil wajib diisi.',
                    'representative_whatsapp.regex' => 'Nomor WhatsApp wakil harus berisi 9–15 digit, dapat diawali +.',
                    'representative_note.max' => 'Catatan petugas maksimal 1.000 karakter.',
                ])->validate();
                $pickup = Pickup::updateOrCreate(['ticket_id' => $t->id], [
                    'user_id' => $user, 'collected_at' => Registration::time(), 'revoked_at' => null,
                    'collection_method' => $data['collection_method'],
                    'staff_note' => isset($data['representative_note']) ? trim($data['representative_note']) : null,
                    'representative_data' => $data['collection_method'] === 'representative' ? ['name' => $data['representative_name'], 'whatsapp' => $data['representative_whatsapp']] : null,
                ]);
                Audit::create(['user_id' => $user, 'action' => 'race_pack.collected', 'subject' => $t->id, 'private_data' => $pickup->receiver($t->name, true)]);
            }

            return $this->preview($t);
        }, 3);
    }

    public function correct(string $id, int $user, string $reason): void
    {
        DB::transaction(function () use ($id, $user, $reason) {
            $ticket = Ticket::lockForUpdate()->findOrFail($id);
            $pickup = Pickup::where('ticket_id', $id)->whereNull('revoked_at')->firstOrFail();
            $pickup->update(['revoked_at' => Registration::time()]);
            Audit::create(['user_id' => $user, 'action' => 'race_pack.corrected', 'subject' => $id, 'reason' => $reason, 'private_data' => ['receiver' => $pickup->receiver($ticket->name, true), 'collected_at' => $pickup->collected_at->toIso8601String(), 'staff_id' => $pickup->user_id]]);
        }, 3);
    }

    public function enqueue(int $booth, string $token, string $key): void
    {
        DB::transaction(function () use ($booth, $token, $key) {
            Booth::lockForUpdate()->findOrFail($booth);
            $t = $this->ticket($token);
            $t = Ticket::lockForUpdate()->findOrFail($t->id);
            abort_unless($t->status === 'valid', 422, 'Tiket tidak berlaku.');
            if (BoothEntry::where('booth_id', $booth)->where(fn ($q) => $q->where('request_key', $key)->orWhere(fn ($q) => $q->where('ticket_id', $t->id)->whereIn('status', ['queued', 'showing'])))->exists()) {
                return;
            }
            BoothEntry::create(['id' => (string) Str::uuid(), 'booth_id' => $booth, 'ticket_id' => $t->id, 'request_key' => $key]);
        }, 3);
    }

    public function scanBooth(int $booth, string $token, string $key, int $user): void
    {
        DB::transaction(function () use ($booth, $token, $key, $user) {
            $display = Booth::lockForUpdate()->findOrFail($booth);
            $ticket = $this->ticket($token);
            $receipt = Audit::where('action', 'booth.scanned')->where('subject', $booth.':'.$key)->first();
            if ($receipt) {
                abort_unless(($receipt->private_data['ticket_id'] ?? null) === $ticket->id, 422, 'Kode permintaan sudah digunakan.');

                return;
            }
            $previous = BoothEntry::where('booth_id', $booth)->where('request_key', $key)->first();
            if ($previous) {
                abort_unless($previous->ticket_id === $ticket->id, 422, 'Kode permintaan sudah digunakan.');

                return;
            }
            $this->enqueue($booth, $token, $key);
            $entry = BoothEntry::where('booth_id', $booth)->where('ticket_id', $ticket->id)->whereIn('status', ['queued', 'showing'])->firstOrFail();
            if ($entry->status !== 'showing' || $display->current_ticket_id !== $ticket->id) {
                $this->control($booth, 'show', $entry->id, $user);
            }
            // Simpan juga retry scan yang memakai entri aktif tanpa membuat riwayat peserta ganda.
            Audit::create(['user_id' => $user, 'action' => 'booth.scanned', 'subject' => $booth.':'.$key, 'private_data' => ['ticket_id' => $ticket->id]]);
        }, 3);
    }

    public function control(int $id, string $command, ?string $entry, int $user): void
    {
        DB::transaction(function () use ($id, $command, $entry, $user) {
            $booth = Booth::lockForUpdate()->findOrFail($id);
            $item = $entry ? BoothEntry::where('booth_id', $id)->findOrFail($entry) : null;
            if ($command === 'remove') {
                abort_unless($item && $item->status === 'queued', 422);
                $item->update(['status' => 'removed']);
            } elseif (in_array($command, ['show', 'next', 'reset'])) {
                if ($command === 'next') {
                    $item = BoothEntry::where('booth_id', $id)->where('status', 'queued')->whereIn('ticket_id', Ticket::where('status', 'valid')->select('id'))->orderBy('sequence')->first();
                }
                if ($command === 'show') {
                    abort_unless($item && in_array($item->status, ['queued', 'done', 'showing']), 422);
                }
                $ticket = $item ? Ticket::lockForUpdate()->findOrFail($item->ticket_id) : null;
                if ($command !== 'reset' && $ticket) {
                    abort_unless($ticket->status === 'valid', 422, 'Tiket tidak berlaku.');
                }
                BoothEntry::where('booth_id', $id)->where('status', 'showing')->update(['status' => 'done']);
                if ($command === 'reset') {
                    $ticket = null;
                } elseif ($item) {
                    // Tampilkan ulang tidak menciptakan dua entri aktif untuk tiket yang sama.
                    BoothEntry::where('booth_id', $id)->where('ticket_id', $ticket->id)->where('status', 'queued')->where('id', '!=', $item->id)->update(['status' => 'removed']);
                    $item->update(['status' => 'showing']);
                }
                $booth->update(['current_ticket_id' => $ticket?->id]);
            }
            Audit::create(['user_id' => $user, 'action' => 'booth.'.$command, 'subject' => (string) $id]);
        }, 3);
    }
}
