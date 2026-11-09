<?php

namespace Tests\Support;

use App\Models\Allocation;
use App\Models\Batch;
use App\Models\EventSetting;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\ParticipantType;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Support\Facades\DB;

trait EventFixture
{
    use RegionFixture;

    protected function fixture(int $quota = 20): array
    {
        // Regresi lama memakai prefix tersimpan 52/53; default instalasi baru diuji terpisah.
        DB::table('bib_series')->where('lane', 'public')->update(['prefix' => '52']);
        DB::table('bib_series')->where('lane', 'internal')->update(['prefix' => '53']);
        $this->fakeRegions();
        EventSetting::findOrFail(1)->update(['reservation_minutes' => 10, 'jersey_sizes' => ['S', 'M', 'L']]);
        $institution = Institution::create(['name' => 'Instansi Uji (data sintetis)', 'prefix' => '05']);
        EventSetting::findOrFail(1)->update(['public_institution_id' => $institution->id]);
        $batch = Batch::create(['name' => 'Batch Uji', 'status' => 'open', 'opens_at' => Registration::time()->subDay(), 'closes_at' => Registration::time()->addDay()]);
        $allocation = Allocation::create(['batch_id' => $batch->id, 'activity_id' => 1, 'participant_type_id' => ParticipantType::where('code', 'public')->value('id'), 'quota' => $quota, 'lane' => 'public']);

        return [$institution, $batch, $allocation];
    }

    protected function input($institution, $allocation, int $number = 1): array
    {
        return ['nik' => str_pad((string) $number, 16, '0', STR_PAD_LEFT), 'whatsapp' => '081234567890', 'institution_id' => $institution->id, 'institution_name' => $institution->name, 'allocation_id' => $allocation->id];
    }

    protected function invitationFixture(Batch $batch, ?Institution $institution = null, int $limit = 3): array
    {
        $token = bin2hex(random_bytes(32));
        $invitation = Invitation::create(['name' => 'Undangan Uji (sintetis)', 'batch_id' => $batch->id, 'institution_id' => $institution?->id, 'max_uses' => $limit, 'expires_at' => Registration::time()->addDay(), 'active' => true, 'token_hash' => hash('sha256', $token), 'token' => $token]);
        $allocations = [];
        foreach ([1, 2, 3] as $activity) {
            $allocations[] = Allocation::firstOrCreate(['batch_id' => $batch->id, 'activity_id' => $activity, 'participant_type_id' => ParticipantType::where('code', 'internal')->value('id'), 'lane' => 'internal'], ['quota' => 20]);
        }

        return [$invitation, $token, ['id' => $invitation->id, 'token_hash' => $invitation->token_hash], $allocations];
    }

    protected function legacyInvitationHold(array $input)
    {
        $this->get('/daftar-undangan');
        $hold = app(Registration::class)->reserve($input, session('registration_owner'), session('invitation_grant'));
        $this->withSession(['reservation_id' => $hold->id]);

        return $this->get('/daftar-undangan');
    }

    protected function occupyBibs(string $lane, int $count = 9998): void
    {
        $prefix = DB::table('bib_series')->where('lane', $lane)->value('prefix');
        DB::insert("INSERT INTO bib_numbers (bib, lane, number) SELECT ? || lpad(n::text, 4, '0'), ?, n FROM generate_series(1, ?) AS n", [$prefix, $lane, $count]);
    }

    protected function markLegacy(Reservation $hold, Institution $institution): void
    {
        DB::table('bib_numbers')->where('reservation_id', $hold->id)->delete();
        $hold->update(['bib_lane' => null, 'institution_name' => null, 'institution_id' => $institution->id]);
    }

    protected function answers(): array
    {
        return ['name' => 'Peserta Uji Sintetis', 'gender' => 'Laki-laki', 'province_id' => '32', 'regency_id' => '32.73', 'district_id' => '32.73.01', 'village_id' => '32.73.01.1001', 'birth_date' => '2000-01-01', 'emergency_contact' => '081234567891', 'address' => 'Alamat data sintetis untuk pengujian', 'jersey_size' => 'M', 'blood_type' => 'Tidak tahu', 'medical_history' => null, 'consent' => true];
    }

    private ?User $validationAdmin = null;

    protected function reviewer(): User
    {
        return $this->validationAdmin ??= User::factory()->create(['name' => 'Admin Validasi Sintetis', 'role' => 'admin', 'active' => true]);
    }

    protected function issue(Registration $service, string $id, string $owner, array $answers): Ticket
    {
        $service->owned($id, $owner);
        if ($ticket = Ticket::where('reservation_id', $id)->first()) {
            return $ticket;
        }
        $submission = $service->submit($id, $owner, $answers);

        return $service->approve($submission->id, $this->reviewer());
    }

    protected function approveSubmitted(string $reservation): Ticket
    {
        return app(Registration::class)->approve(Submission::where('reservation_id', $reservation)->firstOrFail()->id, $this->reviewer());
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'active' => true]);
    }
}
