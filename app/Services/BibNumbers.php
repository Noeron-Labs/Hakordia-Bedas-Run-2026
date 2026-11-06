<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class BibNumbers
{
    public static function participantCode(?string $gender, int $activity): ?string
    {
        $gender = ['Laki-laki' => 'M', 'Perempuan' => 'F'][$gender ?? ''] ?? null;
        $category = [1 => '5', 2 => '2', 3 => '2'][$activity] ?? null;

        return $gender && $category ? $gender.$category : null;
    }

    // Dipanggil di dalam lock event_settings yang juga melindungi kuota dan draf.
    public function releaseExpired(): void
    {
        $expired = Reservation::whereIn('status', ['expired', 'cancelled', 'rejected'])->select('id');
        DB::table('bib_numbers')->whereNull('invitation_id')->whereIn('reservation_id', $expired)->delete();
        DB::table('bib_numbers')->whereNotNull('invitation_id')->whereIn('reservation_id', $expired)->update(['reservation_id' => null]);
    }

    public function available(string $lane, ?int $ignoreDraft = null): array
    {
        $prefix = DB::table('bib_series')->where('lane', $lane)->value('prefix');
        $used = DB::table('bib_numbers')->where('lane', $lane)->where(fn ($q) => $q->whereNull('reservation_id')->orWhereNotNull('invitation_id')->orWhereIn('reservation_id', Reservation::whereIn('status', ['converted', 'submitted'])->orWhere(fn ($r) => $r->where('status', 'held')->where('expires_at', '>', Registration::time()))->select('id')))->pluck('number')->all();
        if (in_array($lane, ['internal', 'inclusive'], true)) {
            // Nomor khusus belum tahu seri akhir sampai peserta melengkapi data; lindungi urutannya pada kedua seri.
            $reserved = DB::table('bib_numbers')->whereIn('lane', ['internal', 'inclusive'])->where('lane', '!=', $lane)
                ->whereNotNull('invitation_id')->when($ignoreDraft, fn ($q) => $q->where('invitation_id', '!=', $ignoreDraft))
                ->where(fn ($q) => $q->whereNull('reservation_id')->orWhereIn('reservation_id', Reservation::where('status', 'held')->where('expires_at', '>', Registration::time())->select('id')))
                ->pluck('number')->all();
            $used = [...$used, ...$reserved];
        }
        $legacy = Ticket::where('bib', 'like', $prefix.'%')->pluck('bib')->all();
        $legacy = array_fill_keys($legacy, true);
        $used = array_fill_keys($used, true);
        $available = [];
        for ($n = 1; $n <= 9999; $n++) {
            if (! isset($used[$n]) && ! isset($legacy[$this->format($prefix, $n)])) {
                $available[] = $n;
            }
        }

        return $available;
    }

    public function format(string $prefix, int $number): string
    {
        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    public function book(Invitation $draft, int $number): void
    {
        if (! in_array($number, $this->available('internal'), true) || ! in_array($number, $this->available('inclusive'), true)) {
            Registration::fail('Nomor BIB sudah dipesan, sedang digunakan, atau sudah terbit. Pilih nomor lain.');
        }
        $prefix = DB::table('bib_series')->where('lane', 'internal')->value('prefix');
        DB::table('bib_numbers')->insert(['bib' => $this->format($prefix, $number), 'lane' => 'internal', 'number' => $number, 'invitation_id' => $draft->id]);
    }

    public function assign(Reservation $hold, ?Invitation $invitation): void
    {
        $special = $invitation ? DB::table('bib_numbers')->where('invitation_id', $invitation->id)->first() : null;
        if ($special) {
            if ($special->reservation_id !== null) {
                Registration::fail('Nomor BIB khusus masih digunakan reservasi lain.');
            }
            $prefix = DB::table('bib_series')->where('lane', $hold->bib_lane)->value('prefix');
            if ($special->lane !== $hold->bib_lane && ! in_array($special->number, $this->available($hold->bib_lane, $invitation->id), true)) {
                Registration::fail('Nomor BIB khusus tidak tersedia pada seri peserta. Hubungi panitia.');
            }
            DB::table('bib_numbers')->where('bib', $special->bib)->update(['bib' => $this->format($prefix, $special->number), 'lane' => $hold->bib_lane, 'reservation_id' => $hold->id]);

            return;
        }
        $number = $this->available($hold->bib_lane)[0] ?? null;
        if (! $number) {
            Registration::fail('Kapasitas nomor BIB jalur ini sudah penuh.');
        }
        $prefix = DB::table('bib_series')->where('lane', $hold->bib_lane)->value('prefix');
        DB::table('bib_numbers')->insert(['bib' => $this->format($prefix, $number), 'lane' => $hold->bib_lane, 'number' => $number, 'reservation_id' => $hold->id]);
    }
}
