<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Booth;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class CompanionTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    private function pairInput($i, $allocation, int $number = 1): array
    {
        return [...$this->input($i, $allocation, $number), ...$this->answers(), 'is_disabled' => true, 'has_companion' => true, 'companion' => [...$this->answers(), 'nik' => str_pad((string) ($number + 1000), 16, '0', STR_PAD_LEFT), 'whatsapp' => '081234567890', 'name' => 'Pendamping Uji Sintetis', 'gender' => 'Perempuan', 'province' => 'Nama palsu diabaikan']];
    }

    private function fixturePair(bool $personal = false, int $limit = 3): array
    {
        [$i, $batch] = $this->fixture();
        [$invitation, $token, $grant, $allocations] = $this->invitationFixture($batch, $i, $limit);
        if ($personal) {
            $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['name' => 'Penerima Khusus Sintetis', 'batch_id' => $batch->id, 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
            $invitation = Invitation::whereNotNull('draft_data')->sole();
            $token = $invitation->token;
            $grant = ['id' => $invitation->id, 'token_hash' => $invitation->token_hash];
        }
        $this->get('/undangan/'.$token);

        return [$i, $invitation, $grant, $allocations[1]];
    }

    public function test_non_disabled_principal_cannot_submit_a_companion_through_http_or_service(): void
    {
        [$institution, $invitation, $grant, $allocation] = $this->fixturePair(true);
        $input = [...$this->pairInput($institution, $allocation), 'is_disabled' => false];
        $bibs = DB::table('bib_numbers')->orderBy('lane')->pluck('bib', 'lane')->all();
        foreach ([$input, collect($input)->except('is_disabled')->all(), [...$input, 'is_disabled' => '0']] as $payload) {
            $this->post('/reservasi-undangan', $payload)->assertRedirect('/daftar-undangan')
                ->assertSessionHasErrors('has_companion')->assertSessionMissing('_old_input.companion');
            $this->assertDatabaseCount('reservations', 0);
            $this->assertDatabaseCount('submissions', 0);
        }
        try {
            app(Registration::class)->submitInvitation($input, 'direct-owner', $grant);
            $this->fail('Pendamping tanpa disabilitas harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('has_companion', $exception->errors());
        }
        $this->assertSame($bibs, DB::table('bib_numbers')->orderBy('lane')->pluck('bib', 'lane')->all());
        $this->assertSame(1, $invitation->fresh()->max_uses);
        $this->assertSame(20, app(Registration::class)->counts($allocation)['available']);
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_disabled_principal_can_register_without_a_companion_and_use_one_slot(): void
    {
        [$institution, $invitation, , $allocation] = $this->fixturePair(true);
        $input = [...$this->pairInput($institution, $allocation), 'has_companion' => false, 'companion' => ['nik' => 'ignored']];
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('submissions', 1);
        $submission = Submission::sole();
        $this->assertTrue($submission->private_data['is_disabled']);
        $this->assertFalse($submission->private_data['has_companion']);
        $this->assertArrayNotHasKey('companion', $submission->private_data);
        $this->assertSame(1, $invitation->fresh()->max_uses);
        $this->assertSame(19, app(Registration::class)->counts($allocation)['available']);
        $this->assertSame('inclusive', Reservation::sole()->bib_lane);
    }

    public function test_pair_is_submitted_once_approved_together_and_receipt_contains_two_private_ticket_links(): void
    {
        [$i, $invitation, , $allocation] = $this->fixturePair();
        $input = $this->pairInput($i, $allocation);
        $this->get('/daftar-undangan');
        $this->assertDatabaseCount('reservations', 0);
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $root = Reservation::whereNull('parent_reservation_id')->sole();
        $child = Reservation::where('parent_reservation_id', $root->id)->sole();
        $this->assertSame($root->allocation_id, $child->allocation_id);
        $this->assertSame($root->institution_name, $child->institution_name);
        $this->assertSame(2, Submission::where('status', 'pending')->count());
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 2, 'available' => 18], app(Registration::class)->counts($allocation));
        $this->assertSame(1, $invitation->fresh()->counts(Registration::time())['available']);
        $primary = Submission::where('reservation_id', $root->id)->sole();
        $companion = Submission::where('reservation_id', $child->id)->sole();
        $this->assertTrue($primary->private_data['is_disabled']);
        $this->assertSame('Jawa Barat', $companion->private_data['province']);
        $this->assertArrayNotHasKey('companion', $primary->private_data);
        $this->assertStringNotContainsString('is_disabled', DB::table('submissions')->where('id', $primary->id)->value('private_data'));
        $this->post('/reservasi-undangan', $input)->assertRedirect('/pendaftaran/'.$primary->id);
        $this->assertDatabaseCount('submissions', 2);
        $this->get('/pendaftaran/'.$primary->id)->assertInertia(fn (Assert $p) => $p->has('members', 2)->where('members.0.role', 'Peserta utama')->where('members.1.role', 'Pendamping')->where('members.0.qr_url', null)->missing('members.0.answers'));
        $this->actingAs($this->admin())->get('/admin/validasi?q=Pendamping')->assertInertia(fn (Assert $p) => $p->has('submissions.data', 1)->where('submissions.data.0.participant_count', 2)->missing('submissions.data.0.private_data'));
        $this->getJson('/admin/validasi/'.$primary->id)->assertOk()->assertJsonPath('members.0.answers.is_disabled', true)->assertJsonPath('members.1.answers.nik', $input['companion']['nik']);
        $this->post('/admin/validasi/'.$companion->id, ['decision' => 'valid'])->assertSessionHasNoErrors();
        $this->assertSame(2, Submission::where('status', 'valid')->count());
        $this->assertDatabaseCount('tickets', 2);
        $tickets = Ticket::orderBy('bib')->get();
        $this->assertSame(['M2 70001', 'F2 70002'], $tickets->map->displayBib()->all());
        $this->assertNotSame($tickets[0]->qr_token, $tickets[1]->qr_token);
        $this->assertNotSame($tickets[0]->access_token, $tickets[1]->access_token);
        $this->get('/pendaftaran/'.$primary->id)->assertInertia(fn (Assert $p) => $p->has('members', 2)->where('members.0.bib', 'M2 70001')->where('members.1.bib', 'F2 70002')->where('members.0.qr_url', '/tiket/'.$tickets[0]->access_token.'/qr'));
        foreach ($tickets as $ticket) {
            $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $p) => $p->where('ticket.name', $ticket->name)->missing('ticket.is_disabled')->missing('members'));
            $this->get('/tiket/'.$ticket->access_token.'/qr')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
            $this->get('/tiket/'.$ticket->access_token.'/unduh')->assertOk()->assertHeader('Content-Type', 'image/png');
        }
        $this->post('/admin/validasi/'.$primary->id, ['decision' => 'valid'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tickets', 2);
        $this->assertSame(2, Audit::where('action', 'submission.approved')->count());
        $this->post('/cek-tiket', ['nik' => $input['nik']])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.ticket.name', $primary->name)
            ->where('result.access', $tickets[0]->access_token)->where('result.qr_code', $tickets[0]->qr_token)
            ->has('result.companion', 3)->has('result.companion.ticket', 7)
            ->where('result.ticket.batch', 'Batch Uji')->where('result.companion.ticket.batch', 'Batch Uji')
            ->where('result.companion.ticket.name', 'Pendamping Uji Sintetis')->where('result.companion.ticket.bib', 'F2 70002')
            ->where('result.companion.access', $tickets[1]->access_token)->where('result.companion.qr_code', $tickets[1]->qr_token)
            ->missing('result.ticket.is_disabled')->missing('result.companion.ticket.nik')->missing('result.companion.answers'));
        $this->post('/cek-tiket', ['nik' => $input['companion']['nik']])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.ticket.name', 'Pendamping Uji Sintetis')->missing('result.members')->missing('result.companion')->missing('result.ticket.is_disabled'));
        $this->withSession(['registration_owner' => 'other-owner'])->get('/pendaftaran/'.$primary->id)->assertForbidden();
    }

    public function test_lookup_does_not_expose_companion_without_both_flags_or_when_either_ticket_is_invalid(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $input = $this->pairInput($i, $allocation);
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $root = Reservation::whereNull('parent_reservation_id')->sole();
        $submission = Submission::where('reservation_id', $root->id)->sole();
        $this->approveSubmitted($root->id);
        $this->post('/cek-tiket', ['nik' => $input['nik']])->assertSessionHasNoErrors();
        foreach (['is_disabled', 'has_companion'] as $flag) {
            $submission->update(['private_data' => [...$submission->private_data, $flag => false]]);
            $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'valid')->missing('result.companion'));
            $submission->update(['private_data' => [...$submission->private_data, $flag => true]]);
        }
        $child = Ticket::where('reservation_id', '!=', $root->id)->sole();
        $child->update(['status' => 'cancelled']);
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'valid')->missing('result.companion'));
        $child->update(['status' => 'valid']);
        Ticket::where('reservation_id', $root->id)->sole()->update(['status' => 'cancelled']);
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'rejected')->missing('result.companion')->missing('result.access')->missing('result.qr_code'));
    }

    public function test_pending_and_rejected_pair_lookup_never_exposes_tickets_or_companion(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $input = $this->pairInput($i, $allocation);
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $this->post('/cek-tiket', ['nik' => $input['nik']])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'pending')->missing('result.ticket')->missing('result.companion')->missing('result.answers'));
        $primary = Submission::where('reservation_id', Reservation::whereNull('parent_reservation_id')->sole()->id)->sole();
        $this->actingAs($this->admin())->post('/admin/validasi/'.$primary->id, ['decision' => 'rejected', 'reason' => 'Alasan paket sintetis'])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'rejected')->where('result.reason', 'Alasan paket sintetis')->missing('result.ticket')->missing('result.companion')->missing('result.access')->missing('result.qr_code'));
    }

    public function test_personal_invitation_allows_one_pair_and_only_primary_receives_special_bib(): void
    {
        [$i, $invitation, , $allocation] = $this->fixturePair(true);
        $input = $this->pairInput($i, $allocation);
        $this->assertSame(1, $invitation->max_uses);
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $root = Reservation::whereNull('parent_reservation_id')->sole();
        $this->assertSame(2, $invitation->fresh()->max_uses);
        $this->assertSame($root->identity_id, $invitation->fresh()->draft_identity_id);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'invitation_id' => $invitation->id, 'reservation_id' => $root->id]);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70002', 'invitation_id' => null]);
        $this->assertSame($input['name'], Submission::where('reservation_id', $root->id)->sole()->name);
        $this->assertSame($input['name'], $invitation->fresh()->name);
        $this->assertSame($input['name'], $invitation->fresh()->draft_data['name']);
        $this->assertSame('Pendamping Uji Sintetis', Submission::where('reservation_id', '!=', $root->id)->sole()->name);
        $this->post('/reservasi-undangan', $this->pairInput($i, $allocation, 20))->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('submissions', 2);
    }

    public function test_one_slot_or_one_group_use_blocks_pair_without_changing_any_record(): void
    {
        [$i, $invitation, , $allocation] = $this->fixturePair();
        $input = $this->pairInput($i, $allocation);
        $allocation->update(['quota' => 1]);
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('registration');
        $allocation->update(['quota' => 20]);
        $invitation->update(['max_uses' => 1]);
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
    }

    public function test_duplicate_nik_invalid_companion_and_missing_consent_block_whole_pair(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $input = $this->pairInput($i, $allocation);
        foreach (['nik' => $input['nik'], 'consent' => false, 'gender' => '', 'village_id' => 'wrong', 'name' => 'Nama S.Kom'] as $field => $value) {
            $bad = $input;
            $bad['companion'][$field] = $value;
            $this->post('/reservasi-undangan', $bad)->assertSessionHasErrors('companion.'.($field === 'village_id' ? 'village_id' : $field))->assertSessionMissing('_old_input.companion');
            $this->assertDatabaseCount('reservations', 0);
        }
        $this->post('/reservasi-undangan', [...$input, 'companion' => [...$input['companion'], 'allocation_id' => $allocation->id]])->assertSessionHasErrors('companion');
        $this->post('/reservasi-undangan', [...$input, 'companion' => [...$input['companion'], 'jersey_size' => 'Invalid']])->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
        $this->post('/reservasi-undangan', [...$this->input($i, $allocation, 1001), ...$this->answers()])->assertSessionHasNoErrors();
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('companion.nik');
        $this->assertDatabaseCount('submissions', 1);
    }

    public function test_companion_is_ignored_when_unchecked_and_disability_does_not_change_category(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $input = $this->pairInput($i, $allocation);
        $this->post('/reservasi-undangan', [...$input, 'has_companion' => false, 'is_disabled' => '0', 'companion' => ['nik' => 'invalid']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('submissions', 1);
        $this->assertFalse(Submission::sole()->private_data['is_disabled']);
        $this->assertArrayNotHasKey('companion', Submission::sole()->private_data);
        $this->assertSame($allocation->id, Reservation::sole()->allocation_id);
        $this->assertNull(Reservation::sole()->parent_reservation_id);
    }

    public function test_rejection_is_atomic_and_keeps_only_special_booking(): void
    {
        [$i, $invitation, , $allocation] = $this->fixturePair(true);
        $this->post('/reservasi-undangan', $this->pairInput($i, $allocation))->assertSessionHasNoErrors();
        $members = Submission::all();
        $this->actingAs($this->admin())->post('/admin/validasi/'.$members[1]->id, ['decision' => 'rejected', 'reason' => 'Alasan paket sintetis'])->assertSessionHasNoErrors();
        $this->assertSame(2, Submission::where('status', 'rejected')->count());
        $this->assertSame(2, Reservation::where('status', 'rejected')->count());
        $this->assertSame(20, app(Registration::class)->counts($allocation)['available']);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('bib_numbers', 1);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'reservation_id' => null, 'invitation_id' => $invitation->id]);
        $this->post('/admin/validasi/'.$members[0]->id, ['decision' => 'valid'])->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_second_ticket_failure_rolls_back_first_ticket_and_both_decisions(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $this->post('/reservasi-undangan', $this->pairInput($i, $allocation))->assertSessionHasNoErrors();
        $root = Reservation::whereNull('parent_reservation_id')->sole();
        $child = Reservation::whereNotNull('parent_reservation_id')->sole();
        $submission = Submission::where('reservation_id', $root->id)->sole();
        $broken = Submission::where('reservation_id', $child->id)->sole();
        $broken->update(['private_data' => [...$broken->private_data, 'gender' => 'Invalid']]);
        $this->actingAs($this->admin())->post('/admin/validasi/'.$submission->id, ['decision' => 'valid'])->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(2, Submission::where('status', 'pending')->count());
        $this->assertSame(0, Audit::where('action', 'submission.approved')->count());
    }

    public function test_scanning_two_tickets_records_pickups_and_booth_entries_independently(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $this->post('/reservasi-undangan', $this->pairInput($i, $allocation))->assertSessionHasNoErrors();
        $this->approveSubmitted(Reservation::whereNull('parent_reservation_id')->sole()->id);
        $ops = app(Operations::class);
        $token = bin2hex(random_bytes(32));
        $booth = Booth::create(['name' => 'Booth pasangan sintetis', 'display_token' => $token, 'display_hash' => hash('sha256', $token)]);
        $admin = $this->admin();
        $tickets = Ticket::orderBy('bib')->get();
        $ops->collect($tickets[0]->qr_token, $admin->id, ['collection_method' => 'representative', 'representative_name' => 'Wakil Paket Sintetis', 'representative_whatsapp' => '089876543210']);
        $this->assertNull($ops->preview($tickets[1])['pickup']);
        foreach ($tickets as $ticket) {
            $ops->collect($ticket->qr_token, $admin->id);
            $ops->collect($ticket->qr_token, $admin->id);
            $ops->enqueue($booth->id, $ticket->qr_token, (string) Str::uuid());
        }
        $this->assertSame('Diwakilkan', $ops->preview($tickets[0])['pickup']['method_label']);
        $this->assertSame('Diambil sendiri', $ops->preview($tickets[1])['pickup']['method_label']);
        $this->assertDatabaseCount('pickups', 2);
        $this->assertDatabaseCount('booth_entries', 2);
    }

    public function test_only_one_bib_number_left_rolls_back_both_people_and_public_cannot_submit_pair(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $this->occupyBibs('inclusive', 9998);
        $this->post('/reservasi-undangan', $this->pairInput($i, $allocation))->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('bib_numbers', 9998);
        $public = Allocation::where('lane', 'public')->sole();
        $this->post('/reservasi', $this->pairInput($i, $public))->assertSessionHasErrors(['has_companion', 'is_disabled', 'companion']);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_database_prevents_more_than_one_companion_for_one_primary(): void
    {
        [$i, , , $allocation] = $this->fixturePair();
        $this->post('/reservasi-undangan', $this->pairInput($i, $allocation))->assertSessionHasNoErrors();
        $child = Reservation::whereNotNull('parent_reservation_id')->sole();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('reservations_parent_reservation_id_unique');
        DB::table('reservations')->insert([...$child->getRawOriginal(), 'id' => (string) Str::uuid()]);
    }
}
