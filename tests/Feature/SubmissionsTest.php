<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BibNumbers;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\EventFixture;
use Tests\TestCase;

class SubmissionsTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_submit_stops_timer_and_keeps_quota_and_bib_until_an_admin_decides(): void
    {
        [$i, , $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $this->assertSame($submission->id, $service->submit($hold->id, 'owner', [])->id);
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame('submitted', $hold->fresh()->status);
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 1, 'available' => 0], $service->counts($a));
        $hold->update(['expires_at' => Registration::time()->subDay()]);
        Cache::flush();
        $this->assertSame(0, $service->expire());
        $this->assertDatabaseHas('bib_numbers', ['bib' => '520001', 'reservation_id' => $hold->id]);
        $this->assertNotContains(1, app(BibNumbers::class)->available('public'));
        $this->assertSame('sold_out', $service->options()[0]['state']);
        $this->assertStringNotContainsString($this->answers()['address'], DB::table('submissions')->value('private_data'));
        $this->expectException(ValidationException::class);
        $service->reserve($this->input($i, $a, 2), 'other');
    }

    public function test_only_active_admin_can_review_and_approval_issues_one_ticket_after_batch_closes(): void
    {
        [$i, $batch, $a] = $this->fixture();
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $this->get('/admin/validasi')->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]));
            $this->get('/admin/validasi')->assertForbidden();
            $this->getJson('/admin/validasi/'.$submission->id)->assertForbidden();
            $this->post('/admin/validasi/'.$submission->id, ['decision' => 'valid'])->assertForbidden();
        }
        $admin = $this->reviewer();
        $this->actingAs($admin)->get('/admin/validasi')->assertInertia(fn (Assert $page) => $page
            ->component('ReviewSubmissions')->has('submissions.data', 1)->missing('submissions.data.0.private_data')->missing('submissions.data.0.identity_id'));
        $this->getJson('/admin/validasi/'.$submission->id)->assertOk()->assertJsonPath('answers.nik', $this->input($i, $a)['nik']);
        $batch->update(['status' => 'closed']);
        $hold->update(['expires_at' => Registration::time()->subDay()]);
        $this->post('/admin/validasi/'.$submission->id, ['decision' => 'valid'])->assertSessionHasNoErrors()->assertRedirect('/admin/validasi');
        $ticket = Ticket::sole();
        $this->assertSame('520001', $ticket->bib);
        $this->assertSame($submission->consented_at->toIso8601String(), $ticket->consented_at->toIso8601String());
        $this->post('/admin/validasi/'.$submission->id, ['decision' => 'valid'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tickets', 1);
        $this->assertSame(1, Audit::where('action', 'submission.approved')->count());
        $this->post('/admin/validasi/'.$submission->id, ['decision' => 'rejected', 'reason' => 'Terlambat'])->assertSessionHasErrors('registration');
        $this->assertSame('valid', $submission->fresh()->status);
    }

    public function test_rejection_releases_automatic_bib_once_and_blocks_resubmission(): void
    {
        [$i, , $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $this->actingAs($this->reviewer())->post('/admin/validasi/'.$submission->id, ['decision' => 'rejected', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame('pending', $submission->fresh()->status);
        $service->reject($submission->id, $this->reviewer(), 'Data belum memenuhi ketentuan acara.');
        $service->reject($submission->id, $this->reviewer(), 'Alasan retry diabaikan.');
        $this->assertSame('Data belum memenuhi ketentuan acara.', $submission->fresh()->rejection_reason);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('bib_numbers', 0);
        $this->assertSame(1, Audit::where('action', 'submission.rejected')->count());
        $this->assertSame(1, $service->counts($a)['available']);
        try {
            $service->reserve($this->input($i, $a), 'retry');
            $this->fail('Pengajuan ditolak didaftarkan ulang.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('nik', $exception->errors());
        }
        $new = $service->reserve($this->input($i, $a, 2), 'next');
        $this->assertDatabaseHas('bib_numbers', ['reservation_id' => $new->id, 'bib' => '520001']);
    }

    public function test_pending_cannot_be_cancelled_and_revoked_admin_cannot_decide(): void
    {
        [$i, , $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        try {
            $service->cancel($hold->id, 'owner');
            $this->fail('Pengajuan dibatalkan oleh peserta.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('registration', $exception->errors());
        }
        $admin = $this->reviewer();
        User::whereKey($admin->id)->update(['active' => false]);
        foreach (['valid', 'rejected'] as $decision) {
            try {
                $decision === 'valid' ? $service->approve($submission->id, $admin) : $service->reject($submission->id, $admin, 'Alasan sintetis');
                $this->fail('Admin nonaktif memberi keputusan.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(1, $service->counts($a)['pending']);
    }

    public function test_rejected_special_invitation_keeps_its_number_booked_for_admin(): void
    {
        [$i, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, null, 1);
        $service = app(Registration::class);
        $service->locked(fn () => app(BibNumbers::class)->book($invitation, 1));
        $hold = $service->reserve($this->input($i, $allocations[0]), 'invited', $grant);
        $submission = $service->submit($hold->id, 'invited', $this->answers());
        $this->assertSame(1, $invitation->counts(Registration::time())['pending']);
        $service->reject($submission->id, $this->reviewer(), 'Tidak sesuai persyaratan.');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'invitation_id' => $invitation->id, 'reservation_id' => null]);
        $this->assertNotContains(1, app(BibNumbers::class)->available('internal'));
        $this->assertSame(0, $service->counts($allocations[0])['pending']);
    }

    public function test_nik_lookup_shows_pending_rejected_or_ticket_without_private_answers(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $this->get('/pendaftaran/'.$submission->id)->assertForbidden();
        $this->withSession(['registration_owner' => 'owner'])->get('/pendaftaran/'.$submission->id)->assertOk()->assertDontSee($hold->whatsapp);
        $this->post('/cek-tiket', ['nik' => $this->input($i, $a)['nik']])->assertSessionHasNoErrors()->assertRedirect('/cek-tiket');
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->component('CheckTicket')->where('result.status', 'pending')->missing('result.ticket')->missing('result.answers'))->assertDontSee($this->input($i, $a)['nik']);
        $ticket = $service->approve($submission->id, $this->reviewer());
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'valid')->where('result.ticket.bib', 'M5 520001')->where('result.access', $ticket->access_token)->missing('result.private_data')->missing('result.ticket.identity_id'))
            ->assertDontSee($hold->whatsapp)->assertDontSee($this->answers()['address']);
        $this->get('/tiket/'.$ticket->access_token.'/qr')->assertOk();
        // A ticket issued before this feature has no submission record and remains searchable.
        $submission->delete();
        $this->post('/cek-tiket', ['nik' => $this->input($i, $a)['nik']])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'valid'));
        $other = $service->reserve($this->input($i, $a, 2), 'other');
        $rejected = $service->submit($other->id, 'other', $this->answers());
        $service->reject($rejected->id, $this->reviewer(), 'Tidak memenuhi ketentuan.');
        $this->post('/cek-tiket', ['nik' => $this->input($i, $a, 2)['nik']])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'rejected')->where('result.reason', 'Tidak memenuhi ketentuan.')->missing('result.access')->missing('result.qr_code')->missing('result.ticket'));
    }

    public function test_lookup_protection_requires_correct_action_and_never_puts_nik_in_redirect_or_old_input(): void
    {
        [$i, , $a] = $this->fixture();
        $hold = app(Registration::class)->reserve($this->input($i, $a), 'owner');
        app(Registration::class)->submit($hold->id, 'owner', $this->answers());
        config(['event.turnstile_local_bypass' => false, 'event.turnstile_secret_key' => 'synthetic', 'event.turnstile_hostname' => 'event.test']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => true, 'hostname' => 'event.test', 'action' => 'registration'])->push(['success' => true, 'hostname' => 'event.test', 'action' => 'ticket_lookup'])]);
        $this->from('/')->post('/cek-tiket', ['nik' => $this->input($i, $a)['nik'], 'turnstile_token' => 'synthetic'])->assertRedirect('/cek-tiket')->assertSessionHasErrors('registration')->assertSessionMissing('_old_input.nik');
        $this->post('/cek-tiket', ['nik' => $this->input($i, $a)['nik'], 'turnstile_token' => 'synthetic'])->assertSessionHasNoErrors()->assertRedirect('/cek-tiket');
        $this->post('/cek-tiket', ['nik' => 'bad'])->assertRedirect('/cek-tiket')->assertSessionHasErrors('nik')->assertSessionMissing('ticket_lookup');
    }

    public function test_lookup_rate_limit_and_expired_grant_do_not_change_database(): void
    {
        $this->fixture();
        for ($i = 0; $i < 6; $i++) {
            $this->post('/cek-tiket', ['nik' => '0000000000000099'])->assertSessionHasErrors('nik');
        }
        $this->post('/cek-tiket', ['nik' => '0000000000000099'])->assertSessionHasErrors(['nik' => 'Terlalu banyak pencarian untuk NIK ini. Coba lagi beberapa menit.']);
        $this->withSession(['ticket_lookup' => ['identity' => 999, 'expires_at' => now()->subMinute()->timestamp]])->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result', null))->assertSessionMissing('ticket_lookup');
        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_pending_submissions_protect_allocation_and_invitation_limits(): void
    {
        [$institution, $batch, $allocation] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'public');
        $service->submit($hold->id, 'public', $this->answers());
        $this->actingAs($this->reviewer())->put('/admin/data/allocations/'.$allocation->id, [...$allocation->only('batch_id', 'activity_id', 'participant_type_id'), 'quota' => 0])
            ->assertSessionHasErrors('registration');
        $this->assertSame(1, $allocation->fresh()->quota);
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, null, 2);
        for ($n = 2; $n <= 3; $n++) {
            $hold = $service->reserve($this->input($institution, $allocations[0], $n), 'invited'.$n, $grant);
            $service->submit($hold->id, 'invited'.$n, $this->answers());
        }
        $this->put('/admin/undangan/'.$invitation->id, ['name' => $invitation->name, 'batch_id' => $batch->id, 'max_uses' => 1, 'expires_at' => $invitation->expires_at->toIso8601String(), 'active' => true])
            ->assertSessionHasErrors('registration');
        $this->assertSame(2, $invitation->fresh()->max_uses);
        $this->assertSame(2, $invitation->counts(Registration::time())['pending']);
    }
}
