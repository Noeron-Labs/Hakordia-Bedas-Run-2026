<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Audit;
use App\Models\Batch;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    private function rejected(callable $action, string $text, string $field = 'registration'): void
    {
        try {
            $action();
            $this->fail('Permintaan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($text, $exception->errors()[$field][0]);
        }
    }

    public function test_link_establishes_session_and_all_three_categories_share_the_same_form_and_ticket_flow(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, $token, $grant, $allocations] = $this->invitationFixture($batch, $institution);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('options', 1)->where('options.0.participant_type', 'Umum'));
        $this->get('/undangan/'.$token)->assertRedirect('/daftar-undangan')->assertSessionHas('invitation_grant.id', $invitation->id);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $page) => $page
            ->component('Register')->has('options', 3)->has('institutions', 0)
            ->where('invitation.institution_id', $institution->id)->where('invitation.accepting', true)
            ->where('options.0.participant_type', 'Undangan')->missing('invitation.token_hash'));
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($institution, $allocations[0])])->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($institution, $allocations[0])])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservations', 1);
        $this->assertSame($invitation->id, $hold->invitation_id);
        $this->get('/daftar')->assertInertia(fn (Assert $p) => $p->where('submission_url', '/pendaftaran/'.Submission::sole()->id));
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->approveSubmitted($hold->id);
        $service = app(Registration::class);
        foreach ([1, 2] as $index) {
            $reservation = $service->reserve($this->input($institution, $allocations[$index], $index + 1), 'owner'.$index, $grant);
            $this->issue($service, $reservation->id, 'owner'.$index, $this->answers());
        }
        $this->assertSame(['530001', '530002', '530003'], Ticket::orderBy('bib')->pluck('bib')->all());
        $this->assertSame(['issued' => 3, 'held' => 0, 'pending' => 0, 'available' => 0], $invitation->counts(Registration::time()));
        $ticket = Ticket::firstOrFail();
        $this->get('/tiket/'.$ticket->access_token)->assertOk();
        $this->get('/tiket/'.$ticket->access_token.'/qr')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_missing_forged_expired_and_inactive_access_never_reserve(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, $token, $grant, $allocations] = $this->invitationFixture($batch, $institution);
        $input = $this->input($institution, $allocations[0]);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $page) => $page->where('invitation.accepting', false)->has('options', 0));
        $this->post('/reservasi-undangan', [...$this->answers(), ...[...$input, 'invitation_id' => $invitation->id]])->assertSessionHasErrors('registration');
        $this->get('/undangan/'.str_repeat('0', 64))->assertRedirect('/daftar-undangan');
        $this->post('/reservasi', [...$input, 'token' => $token, 'lane' => 'internal'])->assertSessionHasErrors('registration');
        $service = app(Registration::class);
        $this->rejected(fn () => $service->reserve($input, 'owner', [...$grant, 'token_hash' => str_repeat('0', 64)]), 'Undangan');
        $invitation->update(['expires_at' => Registration::time()->subSecond()]);
        $this->get('/undangan/'.$token);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $page) => $page->where('invitation.accepting', false));
        $this->post('/reservasi-undangan', [...$this->answers(), ...$input])->assertSessionHasErrors('registration');
        $invitation->update(['active' => false, 'expires_at' => Registration::time()->addDay()]);
        $this->post('/reservasi-undangan', [...$this->answers(), ...$input])->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(0, $institution->fresh()->last_bib);
    }

    public function test_unbound_invitation_can_choose_an_active_institution_and_nik_remains_unique_across_lanes(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [, $token, $grant, $allocations] = $this->invitationFixture($batch);
        $other = Institution::create(['name' => 'Instansi Pilihan QA (sintetis)', 'prefix' => '06']);
        $this->get('/undangan/'.$token);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $page) => $page->where('invitation.institution_id', null)->has('institutions', 0));
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($other, $allocations[2]), 'unbound', $grant);
        $ticket = $this->issue($service, $hold->id, 'unbound', $this->answers());
        $this->assertSame('530001', $ticket->bib);
        $this->rejected(fn () => $service->reserve($this->input($institution, $public), 'public-owner'), 'sudah terdaftar', 'nik');
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_scope_and_schedule_are_checked_by_server_and_invitation_limit_is_not_extra_category_quota(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 10);
        $other = Institution::create(['name' => 'Instansi Lain Sintetis', 'prefix' => '06']);
        $otherBatch = Batch::create(['name' => 'Batch Lain Sintetis', 'status' => 'open', 'opens_at' => Registration::time()->subDay(), 'closes_at' => Registration::time()->addDay()]);
        [, , , $otherAllocations] = $this->invitationFixture($otherBatch, $institution);
        $service = app(Registration::class);
        $targetHold = $service->reserve($this->input($other, $allocations[0], 90), 'target', $grant);
        $this->assertSame($institution->name, $targetHold->institution_name);
        $service->cancel($targetHold->id, 'target');
        $this->rejected(fn () => $service->reserve($this->input($institution, $otherAllocations[0]), 'owner', $grant), 'Batch');
        $this->rejected(fn () => $service->reserve($this->input($institution, $public), 'owner', $grant), 'Batch');
        $batch->update(['status' => 'scheduled', 'opens_at' => Registration::time()->addHour()]);
        $this->rejected(fn () => $service->reserve($this->input($institution, $allocations[0]), 'owner', $grant), 'belum dibuka');
        $batch->update(['opens_at' => Registration::time()->subHour()]);
        $allocations[0]->update(['quota' => 1]);
        $service->reserve($this->input($institution, $allocations[0]), 'owner', $grant);
        $this->rejected(fn () => $service->reserve($this->input($institution, $allocations[0], 2), 'owner2', $grant), 'sedang dipesan');
        $this->assertSame(9, $invitation->counts(Registration::time())['available']);
    }

    public function test_expiry_cancellation_and_confirmation_count_invitation_capacity_once(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 1);
        $service = app(Registration::class);
        $first = $service->reserve($this->input($institution, $allocations[0]), 'first', $grant);
        $this->rejected(fn () => $service->reserve($this->input($institution, $allocations[1], 2), 'second', $grant), 'jatah Undangan');
        $service->cancel($first->id, 'first');
        $service->cancel($first->id, 'first');
        $this->assertSame(1, $invitation->counts(Registration::time())['available']);
        $second = $service->reserve($this->input($institution, $allocations[1], 2), 'second', $grant);
        $second->update(['expires_at' => Registration::time()->subSecond()]);
        $third = $service->reserve($this->input($institution, $allocations[2], 3), 'third', $grant);
        $this->rejected(fn () => $this->issue($service, $second->id, 'second', $this->answers()), 'berakhir');
        $ticket = $this->issue($service, $third->id, 'third', $this->answers());
        $this->assertSame($ticket->id, $this->issue($service, $third->id, 'third', $this->answers())->id);
        $this->assertSame(['issued' => 1, 'held' => 0, 'pending' => 0, 'available' => 0], $invitation->counts(Registration::time()));
        $this->rejected(fn () => $service->reserve($this->input($institution, $allocations[0], 4), 'fourth', $grant), 'sudah habis');
    }

    public function test_active_hold_survives_link_rotation_deactivation_expiry_and_batch_closure(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, $token, $grant, $allocations] = $this->invitationFixture($batch, $institution, 2);
        $this->get('/undangan/'.$token);
        $this->legacyInvitationHold($this->input($institution, $allocations[0]))->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $deadline = $hold->expires_at;
        $invitation->update(['token_hash' => hash('sha256', bin2hex(random_bytes(32))), 'active' => false, 'expires_at' => Registration::time()->subSecond()]);
        $batch->update(['status' => 'closed']);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $page) => $page->where('reservation.id', $hold->id)->where('invitation.accepting', false));
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->assertTrue($deadline->equalTo($hold->fresh()->expires_at));
        $this->approveSubmitted($hold->id);
        $this->assertDatabaseCount('tickets', 1);
        $this->rejected(fn () => app(Registration::class)->reserve($this->input($institution, $allocations[1], 2), 'new-owner', $grant), 'Undangan');
    }

    public function test_scheduled_invitation_countdown_and_partial_reload_do_not_expose_grant_or_personal_data(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, $token] = $this->invitationFixture($batch, $institution);
        $batch->update(['status' => 'scheduled', 'opens_at' => Registration::time()->addHour()]);
        $this->get('/undangan/'.$token);
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/daftar-undangan')), 'X-Inertia-Partial-Component' => 'Register', 'X-Inertia-Partial-Data' => 'options,server_time,invitation'])
            ->get('/daftar-undangan')->assertOk()->assertJsonPath('props.options.0.state', 'scheduled')
            ->assertJsonPath('props.invitation.name', $invitation->name)->assertJsonMissingPath('props.invitation.token_hash')
            ->assertJsonMissingPath('props.invitation_grant')->assertJsonMissingPath('props.reservation')->assertDontSee($token);
    }

    public function test_admin_management_hashes_tokens_and_restricts_changes_to_used_invitation(): void
    {
        [$institution, $batch] = $this->fixture();
        $this->actingAs($this->admin());
        $data = ['name' => 'Undangan Admin Sintetis', 'batch_id' => $batch->id, 'institution_name' => $institution->name, 'institution_id' => $institution->id, 'max_uses' => 2, 'expires_at' => Registration::time()->addDay()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'), 'active' => true];
        $response = $this->post('/admin/undangan', $data)->assertSessionHasNoErrors()->assertRedirect('/admin/undangan-internal');
        $url = session('invitation_url');
        $token = basename($url);
        $invitation = Invitation::sole();
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertSame($token, $invitation->token);
        $this->assertStringNotContainsString($token, DB::table('invitations')->where('id', $invitation->id)->value('token'));
        $this->assertArrayNotHasKey('token', $invitation->toArray());
        $this->assertSame($data['expires_at'], $invitation->expires_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'));
        $this->get('/admin/undangan-internal')->assertInertia(fn (Assert $page) => $page->where('flash.invitation_url', $url)->has('invitations', 1)->where('invitations.0.can_copy_link', true)->missing('invitations.0.token_hash')->missing('invitations.0.token'));
        $this->get('/admin/undangan-internal')->assertInertia(fn (Assert $page) => $page->where('flash.invitation_url', null)->where('invitations.0.can_copy_link', true)->missing('invitations.0.token'));
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $response = $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertOk()->assertExactJson(['url' => $url]);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $this->assertSame(hash('sha256', $token), $invitation->fresh()->token_hash);
        [, , , $allocations] = $this->invitationFixture($batch, $institution);
        $grant = ['id' => $invitation->id, 'token_hash' => $invitation->token_hash];
        $service = app(Registration::class);
        $service->reserve($this->input($institution, $allocations[0]), 'first', $grant);
        $service->reserve($this->input($institution, $allocations[1], 2), 'second', $grant);
        $this->put('/admin/undangan/'.$invitation->id, [...$data, 'max_uses' => 1])->assertRedirect('/admin/undangan-internal')->assertSessionHasErrors('registration');
        $this->put('/admin/undangan/'.$invitation->id, [...$data, 'institution_id' => null, 'institution_name' => null])->assertSessionHasErrors('registration');
        $this->put('/admin/undangan/'.$invitation->id, [...$data, 'active' => false])->assertSessionHasNoErrors();
        $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertOk()->assertExactJson(['url' => $url]);
        $this->post('/admin/undangan/'.$invitation->id.'/tautan')->assertRedirect('/admin/undangan-internal')->assertSessionHasNoErrors();
        $this->assertNotSame($grant['token_hash'], $invitation->fresh()->token_hash);
        $newUrl = session('invitation_url');
        $this->assertSame(basename($newUrl), $invitation->fresh()->token);
        $this->assertSame(hash('sha256', basename($newUrl)), $invitation->fresh()->token_hash);
        $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertOk()->assertExactJson(['url' => $newUrl]);
        $this->assertStringNotContainsString($token, Audit::all()->toJson());
        $this->assertStringNotContainsString(basename($newUrl), Audit::all()->toJson());
        $this->get('/undangan/'.$token);
        $this->assertNull(session('invitation_grant'));
        $this->get('/undangan/'.basename($newUrl))->assertRedirect('/daftar-undangan')->assertSessionHas('invitation_grant.id', $invitation->id);
        $this->get('/daftar-undangan')->assertDontSee($invitation->fresh()->getRawOriginal('token'))->assertInertia(fn (Assert $page) => $page->missing('invitation.token')->missing('invitation.token_hash'));
        $this->delete('/admin/data/institutions/'.$institution->id)->assertSessionHasErrors('registration');
    }

    public function test_admin_routes_require_active_admin_and_invalid_fields_do_not_create_invitations(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation] = $this->invitationFixture($batch, $institution);
        $this->post('/admin/undangan', [])->assertRedirect('/masuk');
        $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertUnauthorized();
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->post('/admin/undangan', [])->assertForbidden();
            $this->put('/admin/undangan/'.$invitation->id, [])->assertForbidden();
            $this->post('/admin/undangan/'.$invitation->id.'/tautan')->assertForbidden();
            $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertForbidden();
        }
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/undangan', ['name' => '', 'max_uses' => 0])->assertRedirect('/admin/undangan-internal')->assertSessionHasErrors(['name', 'max_uses']);
        $valid = ['name' => 'Undangan Uji', 'batch_id' => $batch->id, 'institution_id' => null, 'max_uses' => 2, 'expires_at' => Registration::time()->addDay()->toIso8601String(), 'active' => true];
        $this->put('/admin/undangan/0', $valid)->assertNotFound();
        $this->put('/admin/undangan/bukan-id', $valid)->assertNotFound();
        $admin->update(['active' => false]);
        $this->actingAs($admin->fresh())->post('/admin/undangan/'.$invitation->id.'/tautan')->assertForbidden();
        $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertForbidden();
        $this->assertDatabaseCount('invitations', 1);
    }

    public function test_legacy_links_keep_working_and_require_explicit_rotation_before_they_can_be_copied(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, $token] = $this->invitationFixture($batch, $institution);
        $invitation->update(['token' => null]);
        $this->assertNull($invitation->token);
        $this->actingAs($this->admin());
        $this->get('/admin/undangan-internal')->assertInertia(fn (Assert $page) => $page->where('invitations.0.can_copy_link', false)->missing('invitations.0.token'));
        $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertStatus(409);
        $this->assertSame(hash('sha256', $token), $invitation->fresh()->token_hash);
        $this->get('/undangan/'.$token)->assertSessionHas('invitation_grant.id', $invitation->id);
        $this->post('/admin/undangan/'.$invitation->id.'/tautan')->assertSessionHasNoErrors();
        $url = session('invitation_url');
        $this->get('/admin/undangan-internal');
        $this->get('/admin/undangan-internal')->assertInertia(fn (Assert $page) => $page->where('invitations.0.can_copy_link', true)->where('flash.invitation_url', null));
        $this->getJson('/admin/undangan/'.$invitation->id.'/tautan')->assertOk()->assertExactJson(['url' => $url]);
        $this->getJson('/admin/undangan/0/tautan')->assertNotFound();
        $this->getJson('/admin/undangan/bukan-id/tautan')->assertNotFound();
        $this->get('/panel')->assertDontSee($invitation->fresh()->getRawOriginal('token'))->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
    }
}
