<?php

namespace Tests\Feature;

use App\Models\Identity;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class UntimedInvitationTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_opening_does_not_reserve_and_final_submission_holds_capacity_until_review(): void
    {
        [$i, $batch] = $this->fixture();
        [, $token, , $allocations] = $this->invitationFixture($batch, $i);
        $this->get('/undangan/'.$token);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->where('reservation', null));
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
        $input = $this->input($i, $allocations[1]);
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors(['name', 'consent']);
        $this->assertDatabaseCount('reservations', 0);
        $this->get('/daftar-undangan')->assertOk();
        $this->assertDatabaseCount('identities', 0);
        $this->post('/reservasi-undangan', [...$input, ...$this->answers(), 'gender' => 'Perempuan'])->assertSessionHasNoErrors();
        $submission = Submission::sole();
        $hold = Reservation::sole();
        $this->assertSame('submitted', $hold->status);
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 1, 'available' => 19], app(Registration::class)->counts($allocations[1]));
        $this->assertDatabaseCount('tickets', 0);
        $hold->update(['expires_at' => Registration::time()->subDay()]);
        app(Registration::class)->expire();
        $this->assertSame('submitted', $hold->fresh()->status);
        $batch->update(['status' => 'closed']);
        $ticket = $this->approveSubmitted($hold->id);
        $this->assertSame('F2 530001', $ticket->displayBib());
        $this->assertSame($submission->id, Submission::sole()->id);
    }

    public function test_last_slot_and_invalid_answers_do_not_leave_identity_hold_or_automatic_bib(): void
    {
        [$i, $batch] = $this->fixture();
        [, $token, $grant, $allocations] = $this->invitationFixture($batch, $i);
        $this->get('/undangan/'.$token);
        $this->get('/daftar-undangan');
        $input = [...$this->input($i, $allocations[0]), ...$this->answers()];
        $this->post('/reservasi-undangan', [...$input, 'jersey_size' => 'Tidak tersedia'])->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
        $allocations[0]->update(['quota' => 1]);
        $other = app(Registration::class)->submitInvitation([...$input, 'nik' => '0000000000000002'], 'other', $grant);
        $this->post('/reservasi-undangan', $input)->assertRedirect('/daftar-undangan')->assertSessionHasErrors('registration')->assertSessionMissing('_old_input.nik')->assertSessionMissing('_old_input.address');
        $this->assertDatabaseCount('identities', 1);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('submissions', 1);
        $this->assertSame($other->id, Submission::sole()->id);
    }

    public function test_retry_after_deadline_does_not_need_upstream_or_reuse_captcha_and_other_session_cannot_get_receipt(): void
    {
        [$i, $batch] = $this->fixture();
        [, $token, , $allocations] = $this->invitationFixture($batch, $i);
        $input = [...$this->input($i, $allocations[0]), ...$this->answers()];
        $this->get('/undangan/'.$token);
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $submission = Submission::sole();
        $batch->update(['status' => 'closed']);
        Http::fake(['*' => Http::response([], 503)]);
        config(['event.turnstile_local_bypass' => false]);
        $this->post('/reservasi-undangan', ['nik' => $input['nik']])->assertRedirect('/pendaftaran/'.$submission->id)->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        config(['event.turnstile_local_bypass' => true]);
        $this->withSession(['registration_owner' => 'different-owner']);
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('nik')->assertSessionMissing('message');
        $this->assertDatabaseCount('submissions', 1);
    }

    public function test_deadline_and_revoked_grant_are_checked_at_final_send_and_public_still_has_timed_hold(): void
    {
        [$i, $batch, $public] = $this->fixture();
        [$invitation, $token, , $allocations] = $this->invitationFixture($batch, $i);
        $input = [...$this->input($i, $allocations[0]), ...$this->answers()];
        $this->get('/undangan/'.$token);
        $this->get('/daftar-undangan');
        $invitation->update(['active' => false]);
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('registration');
        $invitation->update(['active' => true]);
        $batch->update(['status' => 'closed']);
        $this->post('/reservasi-undangan', $input)->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('identities', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
        $batch->update(['status' => 'open']);
        $this->post('/reservasi', $this->input($i, $public))->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $this->assertSame('held', $hold->status);
        $this->assertSame(10, $hold->duration_minutes);
        $hold->update(['expires_at' => Registration::time()->subMinute()]);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_own_legacy_hold_is_replaced_atomically_and_failure_preserves_original_hold(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $service = app(Registration::class);
        $input = $this->input($i, $allocations[0]);
        $old = $service->reserve($input, 'owner', $grant);
        $before = $old->getRawOriginal();
        try {
            $service->submitInvitation([...$input, ...$this->answers(), 'jersey_size' => 'Invalid'], 'owner', $grant);
            $this->fail('Ukuran tidak valid harus membatalkan seluruh transaksi.');
        } catch (ValidationException) {
            $this->assertSame($before, $old->fresh()->getRawOriginal());
            $this->assertDatabaseCount('reservations', 1);
        }
        $submission = $service->submitInvitation([...$this->input($i, $allocations[1]), ...$this->answers()], 'owner', $grant);
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertNotSame($old->id, $submission->reservation_id);
        $this->assertSame(0, Reservation::where('status', 'held')->count());
        $this->assertDatabaseCount('bib_numbers', 1);
        $this->assertDatabaseCount('submissions', 1);
    }

    public function test_personal_special_bib_is_kept_before_submit_then_claimed_once_and_rejection_does_not_reopen_link(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch, $i);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Penerima Khusus Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $this->get('/undangan/'.$draft->token);
        $this->get('/daftar-undangan');
        $this->assertNull($draft->fresh()->draft_identity_id);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => null]);
        $this->assertDatabaseCount('identities', 0);
        $this->get('/daftar-undangan')->assertOk();
        $input = [...$this->input($i, $allocations[2]), ...$this->answers()];
        $this->post('/reservasi-undangan', [...$input, 'consent' => false])->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('reservations', 0);
        $this->post('/reservasi-undangan', $input)->assertSessionHasNoErrors();
        $submission = Submission::sole();
        $this->assertSame($input['name'], $submission->name);
        $this->assertSame($input['name'], $draft->fresh()->name);
        $this->assertSame(Identity::sole()->id, $draft->fresh()->draft_identity_id);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => $submission->reservation_id]);
        app(Registration::class)->reject($submission->id, $this->admin(), 'Penolakan sintetis');
        $this->post('/reservasi-undangan', [...$input, 'nik' => '0000000000000002'])->assertSessionHasErrors('registration');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => null]);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(1, DB::table('bib_numbers')->count());
    }
}
