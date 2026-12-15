<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Batch;
use App\Models\EventSetting;
use App\Models\Identity;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\ParticipantType;
use App\Models\Pickup;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Registration
{
    public static function nikHash(string $nik): string
    {
        $key = config('event.nik_hmac_key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new \RuntimeException('NIK_HMAC_KEY belum dikonfigurasi.');
        }

        return hash_hmac('sha256', $nik, $key);
    }

    public static function time(): CarbonImmutable
    {
        return CarbonImmutable::parse(DB::selectOne('SELECT clock_timestamp() AS time')->time);
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['registration' => $message]);
    }

    // Semua mutasi kapasitas mengambil lock yang sama; transaksi selesai sebelum formulir ditampilkan.
    public function locked(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            $settings = EventSetting::query()->lockForUpdate()->findOrFail(1);

            return $callback($settings, self::time());
        }, 3);
    }

    public function expire(): int
    {
        return $this->locked(function ($s, $now) {
            $count = Reservation::where('status', 'held')->where('expires_at', '<=', $now)->update(['status' => 'expired']);
            app(BibNumbers::class)->releaseExpired();

            return $count;
        });
    }

    public function counts(Allocation $allocation, ?CarbonImmutable $now = null): array
    {
        $now ??= self::time();
        $issued = Ticket::where('allocation_id', $allocation->id)->where('status', 'valid')->count();
        $held = Reservation::where('allocation_id', $allocation->id)->where('status', 'held')->where('expires_at', '>', $now)->count();

        $pending = Reservation::where('allocation_id', $allocation->id)->where('status', 'submitted')->count();

        return ['issued' => $issued, 'held' => $held, 'pending' => $pending, 'available' => max(0, $allocation->quota - $allocation->manual_slots - $issued - $held - $pending)];
    }

    public function invitation(?array $grant): ?Invitation
    {
        if (! isset($grant['id'], $grant['token_hash']) || ! is_string($grant['token_hash'])) {
            return null;
        }
        $invitation = Invitation::find($grant['id']);

        return $invitation && hash_equals($invitation->token_hash, $grant['token_hash']) ? $invitation : null;
    }

    public function options(?Invitation $invitation = null): array
    {
        if ($invitation === null && app()->environment('production')) {
            // Hanya tampilan publik; klaim kuota/BIB tetap membaca database di dalam transaksi.
            return Cache::remember('registration:public-options:v1', 2, fn () => $this->freshOptions());
        }

        return $this->freshOptions($invitation);
    }

    private function freshOptions(?Invitation $invitation = null): array
    {
        $now = self::time();
        $batches = Batch::all()->keyBy('id');
        $activities = Activity::all()->keyBy('id');
        $types = ParticipantType::all()->keyBy('id');
        $issued = Ticket::where('status', 'valid')->selectRaw('allocation_id, count(*) as total')->groupBy('allocation_id')->pluck('total', 'allocation_id');
        $held = Reservation::where('status', 'held')->where('expires_at', '>', $now)->selectRaw('allocation_id, count(*) as total')->groupBy('allocation_id')->pluck('total', 'allocation_id');

        $pending = Reservation::where('status', 'submitted')->selectRaw('allocation_id, count(*) as total')->groupBy('allocation_id')->pluck('total', 'allocation_id');

        $lane = $invitation ? 'internal' : 'public';
        $invitationCounts = $invitation?->counts($now);
        $bibLanes = $invitation ? ['internal', 'inclusive'] : ['public'];
        $availableBibs = array_sum(array_map(fn ($series) => count(app(BibNumbers::class)->available($series)), $bibLanes));
        $heldBibs = DB::table('bib_numbers')->whereIn('lane', $bibLanes)->whereNull('invitation_id')->whereIn('reservation_id', Reservation::where('status', 'held')->where('expires_at', '>', $now)->select('id'))->count();
        $special = $invitation ? DB::table('bib_numbers')->where('invitation_id', $invitation->id)->where(fn ($q) => $q->whereNull('reservation_id')->orWhereIn('reservation_id', Reservation::where('expires_at', '<=', $now)->where('status', 'held')->orWhereIn('status', ['expired', 'cancelled'])->select('id')))->exists() : false;
        if ($special) {
            $availableBibs++;
        }

        return Allocation::where('lane', $lane)->when($invitation?->allocation_id, fn ($q) => $q->where('id', $invitation->allocation_id))->when($invitation, fn ($q) => $q->where('batch_id', $invitation->batch_id), fn ($q) => $q->where('activity_id', 1))->get()->filter(fn ($a) => ($batches[$a->batch_id]->lane === null || $batches[$a->batch_id]->lane === $lane) && $batches[$a->batch_id]->status !== 'draft' && $types[$a->participant_type_id]->active && $types[$a->participant_type_id]->code === $lane)->map(function ($a) use ($batches, $activities, $types, $now, $issued, $held, $pending, $invitation, $invitationCounts, $availableBibs, $heldBibs) {
            $b = $batches[$a->batch_id];
            $counts = ['issued' => (int) ($issued[$a->id] ?? 0), 'held' => (int) ($held[$a->id] ?? 0), 'pending' => (int) ($pending[$a->id] ?? 0)];
            $counts['available'] = max(0, $a->quota - $a->manual_slots - $counts['issued'] - $counts['held'] - $counts['pending']);
            $counts['available'] = min($counts['available'], $availableBibs);
            $state = match (true) {
                $invitation && (! $invitation->active || $invitation->expires_at <= $now) => 'closed',
                $b->status === 'closed' || $now >= $b->closes_at => 'closed',
                $now < $b->opens_at => 'scheduled',
                ! in_array($b->status, ['scheduled', 'open']) => 'closed',
                $a->quota <= $a->manual_slots + $counts['issued'] + $counts['pending'] => 'sold_out',
                $availableBibs === 0 && $heldBibs === 0 => 'sold_out',
                $counts['available'] === 0 => 'held',
                default => 'open',
            };
            if ($invitationCounts && $state === 'open' && $invitationCounts['available'] === 0) {
                $state = $invitationCounts['held'] > 0 ? 'held' : 'sold_out';
            }

            return ['id' => $a->id, 'batch' => $b->name, 'activity' => $activities[$a->activity_id]->name, 'participant_type' => $types[$a->participant_type_id]->name, 'state' => $state, 'opens_at' => $b->opens_at->toIso8601String(), 'closes_at' => $b->closes_at->toIso8601String(), ...$counts];
        })->values()->all();
    }

    public function admissionSnapshot(): array
    {
        return DB::transaction(function () {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $options = $this->freshOptions();
            $current = array_values(array_filter($options, fn ($option) => in_array($option['state'], ['open', 'held'], true)));
            $holds = Reservation::whereIn('allocation_id', Allocation::where('lane', 'public')->select('id'))->where('status', 'held')
                ->where('expires_at', '>', self::time())->pluck('id')->mapWithKeys(fn ($id) => [$id => true])->all();

            return ['options' => $options, 'holds' => $holds,
                'remaining' => min(array_sum(array_column($current, 'available')), count(app(BibNumbers::class)->available('public')))];
        });
    }

    public function reserve(array $data, string $owner, ?array $invitationGrant = null, ?Reservation $principal = null): Reservation
    {
        return $this->locked(function ($settings, $now) use ($data, $owner, $invitationGrant, $principal) {
            Reservation::where('status', 'held')->where('expires_at', '<=', $now)->update(['status' => 'expired']);
            app(BibNumbers::class)->releaseExpired();
            $hash = self::nikHash($data['nik']);
            $identity = Identity::firstOrCreate(['nik_hmac' => $hash], ['nik' => $data['nik']]);
            if (Ticket::where('identity_id', $identity->id)->exists()) {
                throw ValidationException::withMessages(['nik' => 'NIK ini sudah terdaftar. Gunakan tautan tiket yang telah disimpan atau hubungi panitia.']);
            }
            if (Submission::where('identity_id', $identity->id)->exists()) {
                throw ValidationException::withMessages(['nik' => 'NIK ini sudah mengirim pendaftaran. Lihat hasilnya pada halaman Cek Tiket.']);
            }
            $existing = Reservation::where('identity_id', $identity->id)->where('status', 'held')->first();
            if ($existing) {
                if ($principal) {
                    throw ValidationException::withMessages(['nik' => 'NIK pendamping masih memiliki reservasi aktif.']);
                }
                if (! hash_equals($existing->owner_hash, hash('sha256', $owner))) {
                    throw ValidationException::withMessages(['nik' => 'NIK memiliki reservasi aktif pada sesi lain. Lanjutkan dari sesi tersebut atau tunggu kedaluwarsa.']);
                }

                return $existing;
            }
            $a = Allocation::findOrFail($data['allocation_id']);
            $b = Batch::findOrFail($a->batch_id);
            $type = ParticipantType::findOrFail($a->participant_type_id);
            if ($b->lane !== null && $b->lane !== $type->code) {
                self::fail('Jalur batch tidak sesuai jenis peserta.');
            }
            $invitation = $this->invitation($invitationGrant);
            if ($invitationGrant !== null || $a->lane === 'internal' || $type->code === 'internal') {
                if (! $invitation || ! $invitation->active || $invitation->expires_at <= $now) {
                    self::fail('Akses Undangan tidak valid, nonaktif, atau sudah kedaluwarsa.');
                }
                if ($a->lane !== 'internal' || $type->code !== 'internal' || $a->batch_id !== $invitation->batch_id || ($invitation->allocation_id !== null && $a->id !== $invitation->allocation_id)) {
                    self::fail('Batch, kategori, atau instansi tidak sesuai Undangan.');
                }
                if ($principal && ($principal->parent_reservation_id !== null || $principal->status !== 'held' || $principal->invitation_id !== $invitation->id || $principal->allocation_id !== $a->id || ! hash_equals($principal->owner_hash, hash('sha256', $owner)))) {
                    self::fail('Data peserta utama dan pendamping tidak sesuai.');
                }
                if (! $principal && $invitation->draft_identity_id && $invitation->draft_identity_id !== $identity->id) {
                    self::fail('NIK tidak sesuai dengan penerima Undangan pribadi ini.');
                }
                $invitationCounts = $invitation->counts($now);
                if ($invitationCounts['available'] < 1) {
                    self::fail($invitationCounts['held'] + $invitationCounts['pending'] > 0 ? 'Seluruh jatah Undangan sedang dipesan atau menunggu validasi admin.' : 'Batas peserta Undangan sudah habis.');
                }
            }
            if (Invitation::where('draft_identity_id', $identity->id)->where('active', true)->where('expires_at', '>', $now)->when($invitation, fn ($q) => $q->where('id', '!=', $invitation->id))->exists()) {
                self::fail('Gunakan tautan Undangan pribadi yang diberikan panitia untuk NIK ini.');
            }
            if (! $type->active || ! in_array($a->activity_id, [1, 2, 3])) {
                self::fail('Kategori tidak tersedia.');
            }
            if ($type->code === 'public') {
                if ($a->activity_id !== 1) {
                    self::fail('Peserta Umum hanya dapat mendaftar Fun Run 5K.');
                }
            }
            if (! in_array($b->status, ['open', 'scheduled']) || $now < $b->opens_at || $now >= $b->closes_at) {
                self::fail('Batch belum dibuka atau sudah ditutup.');
            }
            $counts = $this->counts($a, $now);
            if ($counts['available'] < 1) {
                self::fail($counts['held'] + $counts['pending'] > 0 ? 'Semua slot sedang dipesan atau menunggu validasi admin.' : 'Kuota tiket telah habis.');
            }
            $institutionId = null;
            $institutionName = 'Umum/Perorangan';
            if ($type->code === 'internal') {
                if ($invitation->institution_id) {
                    $institution = Institution::chosen($invitation->institution_id, true);
                    $institutionId = $institution->id;
                    $institutionName = $invitation->institution_name ?? $institution->name;
                } elseif ($invitation->institution_name) {
                    $institutionName = $invitation->institution_name; // Tujuan teks pada tautan lama tetap terkunci.
                } else {
                    $institution = Institution::chosen($data['institution_id'] ?? null);
                    $institutionId = $institution->id;
                    $institutionName = $institution->name;
                }
            }
            if ($institutionName === '' || mb_strlen($institutionName) > 150) {
                self::fail('Isi nama instansi Undangan, maksimal 150 karakter.');
            }
            $hold = Reservation::create(['id' => (string) Str::uuid(), 'identity_id' => $identity->id, 'allocation_id' => $a->id, 'institution_id' => $institutionId, 'institution_name' => $institutionName, 'bib_lane' => $type->code === 'internal' && ($principal || ($data['is_disabled'] ?? false)) ? 'inclusive' : $type->code, 'invitation_id' => $invitation?->id, 'parent_reservation_id' => $principal?->id, 'owner_hash' => hash('sha256', $owner), 'whatsapp' => $data['whatsapp'], 'duration_minutes' => $settings->reservation_minutes, 'expires_at' => $now->addMinutes($settings->reservation_minutes)])->refresh();
            app(BibNumbers::class)->assign($hold, $principal ? null : $invitation);

            return $hold;
        });
    }

    public function invitationSubmission(string $nik, string $owner, array $grant): ?Submission
    {
        $invitation = $this->invitation($grant);
        if (! $invitation) {
            return null;
        }

        return Submission::whereIn('reservation_id', Reservation::where('owner_hash', hash('sha256', $owner))->where('invitation_id', $invitation->id)->whereNull('parent_reservation_id')->whereIn('identity_id', Identity::where('nik_hmac', self::nikHash($nik))->select('id'))->select('id'))->first();
    }

    public function submitInvitation(array $data, string $owner, array $grant): Submission
    {
        if ($previous = $this->invitationSubmission($data['nik'], $owner, $grant)) {
            return $previous;
        }
        if (($data['has_companion'] ?? false) && ! ($data['is_disabled'] ?? false)) {
            throw ValidationException::withMessages(['has_companion' => 'Pendamping hanya diperbolehkan untuk peserta penyandang disabilitas.']);
        }

        return app(GuardianConsent::class)->receive($data, fn ($data) => $this->submitInvitationPrepared($data, $owner, $grant));
    }

    private function submitInvitationPrepared(array $data, string $owner, array $grant): Submission
    {
        return $this->locked(function () use ($data, $owner, $grant) {
            if ($previous = $this->invitationSubmission($data['nik'], $owner, $grant)) {
                return $previous;
            }
            $invitation = $this->invitation($grant);
            if (! $invitation || ! $invitation->active || $invitation->expires_at <= self::time()) {
                self::fail('Akses Undangan tidak valid, nonaktif, atau sudah kedaluwarsa.');
            }
            $existing = Reservation::whereIn('identity_id', Identity::where('nik_hmac', self::nikHash($data['nik']))->select('id'))->where('status', 'held')->where('expires_at', '>', self::time())->first();
            if ($existing) {
                if (! hash_equals($existing->owner_hash, hash('sha256', $owner)) || $existing->invitation_id !== $invitation->id) {
                    throw ValidationException::withMessages(['nik' => 'NIK masih memiliki reservasi lain. Lanjutkan dari sesi tersebut atau tunggu kedaluwarsa.']);
                }
                $existing->update(['status' => 'cancelled']);
                app(BibNumbers::class)->releaseExpired();
            }
            $data['is_disabled'] = (bool) ($data['is_disabled'] ?? false);
            $data['has_companion'] = (bool) ($data['has_companion'] ?? false);
            $paired = $data['has_companion'];
            if ($paired) {
                if (($data['companion']['nik'] ?? null) === $data['nik']) {
                    throw ValidationException::withMessages(['companion.nik' => 'NIK pendamping harus berbeda dari peserta utama.']);
                }
                $allocation = Allocation::findOrFail($data['allocation_id']);
                if ($allocation->lane !== 'internal') {
                    self::fail('Pendaftaran pendamping hanya tersedia pada jalur Undangan.');
                }
                if ($invitation->getRawOriginal('draft_data') !== null) {
                    $invitation->update(['max_uses' => 2]);
                }
                if ($this->counts($allocation)['available'] < 2 || $invitation->counts(self::time())['available'] < 2) {
                    self::fail('Pendaftaran dengan pendamping membutuhkan dua slot. Kuota atau batas Undangan belum mencukupi. Isian Anda tetap tersedia.');
                }
            }
            // Kedua reservasi/pengajuan disimpan bersama; tidak ada hold terpisah sebelum pengiriman.
            $hold = $this->reserve($data, $owner, $grant);
            $child = null;
            if ($paired) {
                try {
                    $childInput = [...collect($data)->only(['allocation_id', 'institution_id', 'institution_name'])->all(), 'nik' => $data['companion']['nik'], 'whatsapp' => $data['companion']['whatsapp']];
                    $child = $this->reserve($childInput, $owner, $grant, $hold);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$key === 'registration' ? $key : 'companion.'.$key => $messages])->all());
                }
            }
            $answers = collect($data)->except(['nik', 'whatsapp', 'allocation_id', 'institution_id', 'institution_name', 'turnstile_token', 'companion'])->all();
            $submission = $this->submitPrepared($hold->id, $owner, $answers);
            if ($child) {
                try {
                    $this->submitPrepared($child->id, $owner, collect($data['companion'])->except(['nik', 'whatsapp'])->all());
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => [$key === 'registration' ? $key : 'companion.'.$key => $messages])->all());
                }
            }

            return $submission;
        });
    }

    public function owned(string $id, string $owner): Reservation
    {
        $r = Reservation::findOrFail($id);
        abort_unless(hash_equals($r->owner_hash, hash('sha256', $owner)), 403);

        return $r;
    }

    public function submit(string $id, string $owner, array $data): Submission
    {
        $this->owned($id, $owner);
        if ($previous = Submission::where('reservation_id', $id)->first()) {
            return $previous;
        }

        return app(GuardianConsent::class)->receive($data, fn ($data) => $this->submitPrepared($id, $owner, $data));
    }

    private function submitPrepared(string $id, string $owner, array $data): Submission
    {
        return $this->locked(function ($settings, $now) use ($id, $owner, $data) {
            $r = $this->owned($id, $owner);
            if ($submission = Submission::where('reservation_id', $r->id)->first()) {
                return $submission;
            }
            if ($r->status !== 'held' || $r->expires_at <= $now) {
                self::fail('Reservasi telah berakhir. Silakan pilih slot kembali.');
            }
            $a = Allocation::findOrFail($r->allocation_id);
            $type = ParticipantType::findOrFail($a->participant_type_id);
            $personalDraft = null;
            if ($type->code === 'internal' || $r->invitation_id !== null) {
                $invitation = $r->invitation_id ? Invitation::find($r->invitation_id) : null;
                if (! $invitation || $type->code !== 'internal' || $a->lane !== 'internal' || $a->batch_id !== $invitation->batch_id || ($r->bib_lane === null && $invitation->institution_id !== null && $r->institution_id !== $invitation->institution_id)) {
                    self::fail('Reservasi tidak memiliki akses Undangan yang sesuai.');
                }
                if ($r->parent_reservation_id === null && $invitation->getRawOriginal('draft_data') !== null) {
                    if (Invitation::where('draft_identity_id', $r->identity_id)->where('id', '!=', $invitation->id)->exists()) {
                        self::fail('NIK sudah terikat pada Undangan pribadi lain. Hubungi panitia.');
                    }
                    $personalDraft = $invitation;
                }
                // Grant dibuktikan saat hold dibuat; expiry/nonaktif/ganti tautan hanya menghentikan hold baru.
                $invitationCounts = $invitation->counts($now);
                if ($invitation->max_uses < $invitationCounts['issued'] + $invitationCounts['held'] + $invitationCounts['pending']) {
                    self::fail('Batas Undangan berubah. Hubungi panitia.');
                }
            }
            ParticipantName::validate($data);
            $initialConfirmed = (bool) ($data['name_initial_confirmed'] ?? false);
            unset($data['name_initial_confirmed']);
            if (! $type->active || ! in_array($a->activity_id, [1, 2, 3])) {
                self::fail('Kategori tidak tersedia. Hubungi panitia.');
            }
            $institution = $r->bib_lane === null ? Institution::lockForUpdate()->findOrFail($r->institution_id) : null;
            if ($institution && (! $institution->active || $institution->last_bib >= 999)) {
                self::fail('Instansi lama tidak tersedia atau nomor BIB penuh.');
            }
            $counts = $this->counts($a, $now);
            if ($a->quota < $a->manual_slots + $counts['issued'] + $counts['held'] + $counts['pending']) {
                self::fail('Kapasitas berubah. Hubungi panitia.');
            }
            if (! in_array($data['jersey_size'], $settings->jersey_sizes, true)) {
                self::fail('Pilih ukuran kaos yang tersedia.');
            }
            if ($personalDraft) {
                $draftData = [...$personalDraft->draft_data, 'name' => $data['name']];
                if (array_key_exists('name_initial_confirmed', $draftData) || $initialConfirmed) {
                    $draftData['name_initial_confirmed'] = $initialConfirmed;
                }
                $personalDraft->update(['name' => $data['name'], 'draft_data' => $draftData, 'draft_identity_id' => $r->identity_id]);
            }
            $submission = Submission::create(['id' => (string) Str::uuid(), 'reservation_id' => $r->id, 'identity_id' => $r->identity_id, 'name' => $data['name'], 'private_data' => $data, 'consented_at' => $now, 'consent_version' => config('event.consent_version')]);
            $r->update(['status' => 'submitted']);

            return $submission;
        });
    }

    public function approve(string $id, User $admin): Ticket
    {
        return $this->locked(function () use ($id, $admin) {
            $tickets = [];
            foreach (Submission::findOrFail($id)->package() as $member) {
                $tickets[$member->id] = $this->approveSingle($member->id, $admin);
            }

            return $tickets[$id];
        });
    }

    private function approveSingle(string $id, User $admin): Ticket
    {
        return $this->locked(function ($settings, $now) use ($id, $admin) {
            $admin = $admin->fresh();
            abort_unless($admin?->active && $admin->role === 'admin', 403);
            $submission = Submission::findOrFail($id);
            if ($submission->status === 'valid') {
                return Ticket::where('reservation_id', $submission->reservation_id)->firstOrFail();
            }
            if ($submission->status !== 'pending') {
                self::fail('Pendaftaran sudah ditolak. Keputusan akhir tidak dapat diubah.');
            }
            $r = Reservation::findOrFail($submission->reservation_id);
            if ($r->status !== 'submitted') {
                self::fail('Pendaftaran tidak berada dalam antrean validasi.');
            }
            $data = $submission->private_data;
            unset($data['guardian_document']);
            $bibCode = BibNumbers::participantCode($data['gender'] ?? null, Allocation::findOrFail($r->allocation_id)->activity_id);
            if (! $bibCode) {
                self::fail('Jenis kelamin atau kategori pendaftaran belum sesuai untuk kode BIB. Hubungi panitia.');
            }
            $institution = $r->bib_lane === null ? Institution::lockForUpdate()->findOrFail($r->institution_id) : null;
            $access = bin2hex(random_bytes(32));
            $qr = bin2hex(random_bytes(32));
            if ($institution) {
                do {
                    if ($institution->last_bib >= 999) {
                        self::fail('Nomor BIB lama penuh. Hubungi panitia.');
                    }
                    $institution->increment('last_bib');
                    $bib = $institution->prefix.str_pad((string) $institution->last_bib, 3, '0', STR_PAD_LEFT);
                } while (Ticket::where('bib', $bib)->exists() || DB::table('bib_numbers')->where('bib', $bib)->exists());
            } else {
                $bib = DB::table('bib_numbers')->where('reservation_id', $r->id)->value('bib');
                if (! $bib) {
                    self::fail('Nomor BIB reservasi tidak tersedia. Hubungi panitia.');
                }
            }
            $ticket = Ticket::create(['id' => (string) Str::uuid(), 'identity_id' => $r->identity_id, 'reservation_id' => $r->id, 'institution_id' => $r->institution_id, 'allocation_id' => $r->allocation_id, 'institution_name' => $r->institution_name, 'bib_lane' => $r->bib_lane, 'bib' => $bib, 'bib_code' => $bibCode, 'name' => $data['name'], 'private_data' => [...$data, 'whatsapp' => $r->whatsapp, 'institution_name' => $r->institution_name], 'jersey_size' => $data['jersey_size'], 'access_hash' => hash('sha256', $access), 'access_token' => $access, 'qr_hash' => hash('sha256', $qr), 'qr_token' => $qr, 'consented_at' => $submission->consented_at, 'consent_version' => $submission->consent_version]);
            $r->update(['status' => 'converted']);
            $submission->update(['status' => 'valid', 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            Audit::create(['user_id' => $admin->id, 'action' => 'submission.approved', 'subject' => $id]);

            return $ticket;
        });
    }

    public function reject(string $id, User $admin, string $reason): Submission
    {
        return $this->locked(function () use ($id, $admin, $reason) {
            foreach (Submission::findOrFail($id)->package() as $member) {
                $this->rejectSingle($member->id, $admin, $reason);
            }

            return Submission::findOrFail($id);
        });
    }

    private function rejectSingle(string $id, User $admin, string $reason): Submission
    {
        if (trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Isi alasan penolakan, maksimal 1.000 karakter.']);
        }

        return $this->locked(function ($settings, $now) use ($id, $admin, $reason) {
            $admin = $admin->fresh();
            abort_unless($admin?->active && $admin->role === 'admin', 403);
            $submission = Submission::findOrFail($id);
            if ($submission->status === 'rejected') {
                return $submission;
            }
            if ($submission->status !== 'pending') {
                self::fail('Tiket sudah terbit. Pendaftaran tidak dapat ditolak.');
            }
            $r = Reservation::findOrFail($submission->reservation_id);
            $submission->update(['status' => 'rejected', 'rejection_reason' => trim($reason), 'reviewed_by' => $admin->id, 'reviewed_at' => $now]);
            $r->update(['status' => 'rejected']);
            app(BibNumbers::class)->releaseExpired();
            Audit::create(['user_id' => $admin->id, 'action' => 'submission.rejected', 'subject' => $id, 'reason' => trim($reason)]);

            return $submission;
        });
    }

    public function cancelTicket(string $id, User $admin, string $reason): void
    {
        abort_unless($admin->active && $admin->role === 'admin', 403);
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi, 5–1.000 karakter.']);
        }
        $this->locked(function () use ($id, $admin, $reason) {
            $ticket = Ticket::findOrFail($id);
            // Lock tiket yang sama dengan serah terima; salah satu operasi harus selesai lebih dahulu.
            $members = $ticket->package()->orderBy('id')->lockForUpdate()->get();
            if (Pickup::whereIn('ticket_id', $members->modelKeys())->exists()) {
                self::fail('Pendaftaran tidak dapat dibatalkan karena race pack peserta atau pendamping sudah diambil.');
            }
            foreach ($members as $member) {
                if ($member->status === 'cancelled') {
                    continue;
                }
                abort_unless($member->status === 'valid', 422, 'Status tiket tidak dapat dibatalkan.');
                $member->update(['status' => 'cancelled']);
                Audit::create(['user_id' => $admin->id, 'action' => 'ticket.cancelled', 'subject' => $member->id, 'reason' => $reason]);
            }
            // Reservasi tetap converted agar nomor BIB terbit tidak dilepas oleh cleanup.
        });
    }

    public function cancel(string $id, string $owner): void
    {
        $this->locked(function () use ($id, $owner) {
            $r = $this->owned($id, $owner);
            if ($r->status === 'submitted') {
                self::fail('Pendaftaran sudah dikirim dan tidak dapat dibatalkan.');
            }
            if ($r->status === 'held') {
                $r->update(['status' => 'cancelled']);
                app(BibNumbers::class)->releaseExpired();
            }
        });
    }
}
