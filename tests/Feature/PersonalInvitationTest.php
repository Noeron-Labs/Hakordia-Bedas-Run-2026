<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Identity;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class PersonalInvitationTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    private function setupDraft(?int $number = 1): array
    {
        [$institution, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $data = ['batch_id' => $batch->id, 'name' => 'Penerima Undangan Sintetis', 'institution_id' => $institution->id, 'number' => $number];
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', $data)->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();

        return [$institution, $batch, $allocations, $draft, $data];
    }

    public function test_admin_only_stores_metadata_and_participant_gets_editable_nik_and_three_categories(): void
    {
        [$i, $batch, , $draft, $data] = $this->setupDraft();
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertNull($draft->draft_identity_id);
        $this->assertNull($draft->allocation_id);
        $this->assertTrue($draft->expires_at->equalTo($batch->closes_at));
        $this->assertEqualsCanonicalizing(['name', 'institution_id', 'institution_name'], array_keys($draft->draft_data));
        $this->get('/admin/undangan-internal')->assertInertia(fn (Assert $p) => $p->has('invitations', 1));
        $this->getJson('/admin/undangan-peserta/'.$draft->id)->assertOk()->assertJsonMissingPath('data.nik')->assertJsonMissingPath('data.whatsapp');
        $this->get('/undangan/'.$draft->token);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->has('options', 3)->where('draft.name', $data['name'])->missing('draft.nik')->missing('draft.whatsapp')->where('invitation.institution_id', $i->id));
        $this->put('/admin/undangan/'.$draft->id, ['name' => 'Jangan jadi kelompok', 'batch_id' => $batch->id, 'institution_id' => $i->id, 'max_uses' => 100, 'expires_at' => $draft->expires_at->toIso8601String(), 'active' => true])->assertNotFound();
        $this->assertSame(1, $draft->fresh()->max_uses);
    }

    public function test_participant_name_replaces_draft_but_admin_institution_remains_locked(): void
    {
        [$i, , $allocations, $draft, $data] = $this->setupDraft();
        $this->get('/undangan/'.$draft->token);
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[1]), 'institution_name' => 'Palsu', 'institution_id' => null, 'gender' => 'Perempuan', 'name' => 'Nama Akhir Peserta'])->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $this->assertSame($hold->identity_id, $draft->fresh()->draft_identity_id);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'gender' => 'Perempuan', 'name' => 'Nama Akhir Peserta', 'institution_name' => 'Palsu'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame($hold->identity_id, $draft->fresh()->draft_identity_id);
        $this->assertSame('Nama Akhir Peserta', Submission::sole()->name);
        $this->assertSame('Nama Akhir Peserta', Submission::sole()->private_data['name']);
        $this->assertSame('Nama Akhir Peserta', $draft->fresh()->name);
        $this->assertSame('Nama Akhir Peserta', $draft->fresh()->draft_data['name']);
        $this->assertArrayNotHasKey('nik', $draft->fresh()->draft_data);
        $this->get('/admin/undangan-peserta')->assertInertia(fn (Assert $p) => $p->where('drafts.0.name', 'Nama Akhir Peserta'));
        $this->getJson('/admin/undangan-peserta/'.$draft->id)->assertJsonPath('data.name', 'Nama Akhir Peserta');
        $ticket = $this->approveSubmitted($hold->id);
        $this->assertSame('F2 530001', $ticket->displayBib());
        $this->assertSame('Nama Akhir Peserta', $ticket->name);
        $this->assertSame('Nama Akhir Peserta', $ticket->private_data['name']);
        $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $p) => $p->where('ticket.name', 'Nama Akhir Peserta'));
        $this->assertSame('Nama Akhir Peserta', app(Operations::class)->poster($ticket)['name']);
        $this->get('/admin/peserta')->assertInertia(fn (Assert $p) => $p->where('tickets.data.0.name', 'Nama Akhir Peserta'));
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor')->assertOk()->streamedContent());
        $this->assertSame('Nama Akhir Peserta', $book->getActiveSheet()->getCell('C6')->getValue());
        $book->disconnectWorksheets();
        $this->assertSame($i->name, $ticket->institution_name);
        $this->assertSame($this->answers()['address'], $ticket->private_data['address']);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertRedirect('/tiket/'.$ticket->access_token);
        $this->assertDatabaseCount('tickets', 1);
        $this->assertSame('Nama Akhir Peserta', $draft->fresh()->name);
    }

    public function test_invalid_names_and_initial_confirmation_do_not_inherit_admin_approval_or_replace_draft(): void
    {
        [$i, , $allocations, $draft, $data] = $this->setupDraft();
        $this->put('/admin/undangan-peserta/'.$draft->id, [...$data, 'name' => 'H. Ahmad Sintetis', 'name_initial_confirmed' => true])->assertSessionHasNoErrors();
        $draft->refresh();
        $this->get('/undangan/'.$draft->token);
        $input = [...$this->input($i, $allocations[1]), ...$this->answers()];
        $this->post('/reservasi-undangan', [...$input, 'name' => 'Nama S.Kom'])->assertSessionHasErrors('name');
        $this->post('/reservasi-undangan', [...$input, 'name' => 'H. Ahmad Sintetis'])->assertSessionHasErrors('name_initial_confirmed');
        $this->assertSame('H. Ahmad Sintetis', $draft->fresh()->name);
        $this->assertTrue($draft->fresh()->draft_data['name_initial_confirmed']);
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('submissions', 0);
        $this->post('/reservasi-undangan', [...$input, 'name' => 'Ahmad Sintetis'])->assertSessionHasNoErrors();
        $this->assertSame('Ahmad Sintetis', $draft->fresh()->name);
        $this->assertFalse($draft->fresh()->draft_data['name_initial_confirmed']);
        $this->post('/reservasi-undangan', [...$input, 'name' => 'Nama dari tab lama'])->assertSessionHasNoErrors();
        $this->assertSame('Ahmad Sintetis', $draft->fresh()->name);
        $this->assertSame('Ahmad Sintetis', Submission::sole()->name);
        $this->assertDatabaseCount('submissions', 1);
    }

    public function test_companion_failure_rolls_back_primary_rename_identity_binding_and_special_bib(): void
    {
        [$i, , $allocations, $draft, $data] = $this->setupDraft();
        $this->get('/undangan/'.$draft->token);
        $before = $draft->draft_data;
        $input = [...$this->input($i, $allocations[1]), ...$this->answers(), 'name' => 'Nama Pengganti Sintetis', 'is_disabled' => true, 'has_companion' => true,
            'companion' => [...$this->answers(), 'name' => 'Pendamping Sintetis', 'nik' => '0000000000000002', 'whatsapp' => '081234567890', 'jersey_size' => 'Ukuran tidak tersedia']];
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('registration');
        $this->assertSame($data['name'], $draft->fresh()->name);
        $this->assertSame($before, $draft->fresh()->draft_data);
        $this->assertNull($draft->fresh()->draft_identity_id);
        $this->assertSame(1, $draft->fresh()->max_uses);
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'invitation_id' => $draft->id, 'reservation_id' => null]);
    }

    public function test_group_invitation_label_is_not_renamed_by_individual_participants(): void
    {
        [$i, $batch] = $this->fixture();
        [$group, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $label = $group->name;
        foreach (['Peserta Pertama', 'Peserta Kedua'] as $n => $name) {
            $submitted = app(Registration::class)->submitInvitation([...$this->input($i, $allocations[1], $n + 1), ...$this->answers(), 'name' => $name], 'group'.$n, $grant);
            $this->assertSame($name, $submitted->name);
            $this->assertSame($label, $group->fresh()->name);
            $this->assertNull($group->fresh()->draft_data);
        }
    }

    public function test_expired_hold_releases_recipient_but_keeps_special_number_until_submission(): void
    {
        [$i, , $allocations, $draft] = $this->setupDraft();
        $service = app(Registration::class);
        $grant = ['id' => $draft->id, 'token_hash' => $draft->token_hash];
        $hold = $service->reserve($this->input($i, $allocations[0]), 'first', $grant);
        $hold->update(['expires_at' => Registration::time()->subSecond()]);
        $second = $service->reserve($this->input($i, $allocations[2], 2), 'second', $grant);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => $second->id, 'invitation_id' => $draft->id]);
        $this->assertNull($draft->fresh()->draft_identity_id);
        $submission = $service->submit($second->id, 'second', $this->answers());
        $this->assertSame($second->identity_id, $draft->fresh()->draft_identity_id);
        $service->reject($submission->id, $this->admin(), 'Penolakan sintetis');
        $this->assertSame(0, $draft->fresh()->counts(Registration::time())['available']);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => null]);
        try {
            $service->reserve($this->input($i, $allocations[0], 3), 'third', $grant);
            $this->fail('Tautan yang sudah mengirim pengajuan tidak boleh dipakai ulang.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('reservations', 2);
        }
        $this->assertDatabaseCount('tickets', 0);
        $this->post('/admin/undangan-peserta/'.$draft->id.'/batalkan')->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('bib_numbers', ['bib' => '530001']);
    }

    public function test_legacy_identity_category_expiry_and_encrypted_answers_remain_compatible(): void
    {
        [$i, $batch, $allocations, $draft, $data] = $this->setupDraft(null);
        $identity = Identity::create(['nik_hmac' => Registration::nikHash('0000000000000010'), 'nik' => '0000000000000010']);
        $answers = [...$this->answers(), 'name' => $data['name'], 'nik' => $identity->nik, 'whatsapp' => '081234567890'];
        $draft->update(['draft_identity_id' => $identity->id, 'allocation_id' => $allocations[2]->id, 'draft_data' => $answers, 'expires_at' => Registration::time()->addHours(2)]);
        $privateBefore = $draft->draft_data;
        $expiry = $draft->expires_at;
        $this->getJson('/admin/undangan-peserta/'.$draft->id)->assertOk()->assertJsonMissingPath('data.nik')->assertJsonMissingPath('data.medical_history');
        $this->get('/undangan/'.$draft->token);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->has('options', 1)->where('draft.nik', $identity->nik));
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[2], 11)])->assertSessionHasErrors('registration');
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[0], 10)])->assertSessionHasErrors('registration');
        $this->legacyInvitationHold($this->input($i, $allocations[2], 10))->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $this->assertSame('M2 530001', $this->issue(app(Registration::class), $hold->id, session('registration_owner'), $this->answers())->displayBib());
        $this->assertSame(collect($privateBefore)->except('name')->all(), collect($draft->fresh()->draft_data)->except('name')->all());
        $this->assertSame($this->answers()['name'], $draft->fresh()->name);
        $this->assertSame($this->answers()['name'], $draft->fresh()->draft_data['name']);
        $this->assertTrue($expiry->equalTo($draft->fresh()->expires_at));
    }

    public function test_private_admin_payload_and_invalid_batches_are_rejected_and_batch_deadline_follows_schedule(): void
    {
        [, $batch, , $draft, $data] = $this->setupDraft();
        foreach (['nik', 'whatsapp', 'birth_date', 'gender', 'address', 'medical_history', 'province_id', 'allocation_id', 'expires_at'] as $field) {
            $this->put('/admin/undangan-peserta/'.$draft->id, [...$data, $field => 'forbidden'])->assertSessionHasErrors($field);
        }
        $public = Batch::create(['name' => 'Batch Umum sintetis', 'lane' => 'public', 'status' => 'draft', 'opens_at' => Registration::time()->subDay(), 'closes_at' => Registration::time()->addDay()]);
        $this->post('/admin/undangan-peserta', [...$data, 'batch_id' => $public->id, 'number' => 2])->assertSessionHasErrors('registration');
        $batch->update(['closes_at' => Registration::time()->subMinute()]);
        $this->post('/admin/undangan-peserta', [...$data, 'number' => 2])->assertSessionHasErrors('registration');
        $batch->update(['lane' => 'internal', 'closes_at' => Registration::time()->addDay()]);
        $close = Registration::time()->addDays(2)->startOfSecond();
        $this->put('/admin/data/batches/'.$batch->id, ['name' => $batch->name, 'lane' => 'internal', 'status' => 'open', 'opens_at' => $batch->opens_at->toIso8601String(), 'closes_at' => $close->toIso8601String()])->assertSessionHasNoErrors();
        $this->assertTrue($close->equalTo($draft->fresh()->expires_at));
        $this->assertDatabaseCount('identities', 0);
    }
}
