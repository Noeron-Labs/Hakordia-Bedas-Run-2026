<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Ticket;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class InvitationBatchDeadlineTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_admin_saves_without_expiry_and_ignores_custom_expiry_from_old_clients(): void
    {
        [$institution, $batch] = $this->fixture();
        $this->invitationFixture($batch, $institution);
        $this->actingAs($this->admin());
        $data = ['name' => 'Undangan otomatis sintetis', 'batch_id' => $batch->id, 'institution_id' => $institution->id, 'max_uses' => 2, 'active' => true];
        $this->post('/admin/undangan', $data)->assertSessionHasNoErrors();
        $invitation = Invitation::where('name', $data['name'])->sole();
        $this->assertTrue($invitation->expires_at->equalTo($batch->closes_at));
        $this->put('/admin/undangan/'.$invitation->id, [...$data, 'expires_at' => Registration::time()->subYear()->toIso8601String()])->assertSessionHasNoErrors();
        $this->assertTrue($invitation->fresh()->expires_at->equalTo($batch->closes_at));
    }

    public function test_schedule_changes_sync_group_and_personal_legacy_links_without_changing_tokens_or_bibs(): void
    {
        [$institution, $batch] = $this->fixture();
        [$group] = $this->invitationFixture($batch, $institution);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'institution_id' => $institution->id, 'name' => 'Peserta Sintetis', 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $draft->update(['allocation_id' => \App\Models\Allocation::where('lane', 'internal')->first()->id]);
        $tokens = Invitation::orderBy('id')->pluck('token_hash', 'id')->all();
        $bibs = DB::table('bib_numbers')->get()->toJson();
        foreach ([Registration::time()->addDays(3), Registration::time()->addHours(1)] as $end) {
            $end = $end->startOfSecond();
            $this->put('/admin/data/batches/'.$batch->id, ['lane' => $batch->lane, 'name' => $batch->name, 'status' => 'open', 'opens_at' => $batch->opens_at->toIso8601String(), 'closes_at' => $end->toIso8601String()])->assertSessionHasNoErrors();
            foreach ([$group, $draft] as $invitation) {
                $this->assertTrue($invitation->fresh()->expires_at->equalTo($end));
            }
        }
        $this->assertSame($tokens, Invitation::orderBy('id')->pluck('token_hash', 'id')->all());
        $this->assertSame($bibs, DB::table('bib_numbers')->get()->toJson());
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_migration_aligns_existing_deadlines_once_without_reissuing_tokens_or_altering_private_drafts(): void
    {
        [$institution, $batch] = $this->fixture();
        [$group] = $this->invitationFixture($batch, $institution);
        $group->update(['expires_at' => Registration::time()->subDay()]);
        $draft = Invitation::create(['name' => 'Draf Lama Sintetis', 'batch_id' => $batch->id, 'max_uses' => 1, 'active' => false, 'expires_at' => Registration::time()->addDays(4), 'token_hash' => hash('sha256', str_repeat('f', 64)), 'token' => str_repeat('f', 64), 'draft_data' => ['name' => 'Draf Lama Sintetis']]);
        $before = $draft->getRawOriginal('draft_data');
        $tokens = Invitation::orderBy('id')->pluck('token_hash', 'id')->all();
        $migration = require base_path('database/migrations/2026_11_09_000019_follow_batch_deadlines_for_invitations.php');
        $migration->up();
        $migration->up();
        foreach ([$group, $draft] as $invitation) {
            $this->assertTrue($invitation->fresh()->expires_at->equalTo($batch->closes_at));
        }
        $this->assertFalse($draft->fresh()->active);
        $this->assertSame($before, $draft->fresh()->getRawOriginal('draft_data'));
        $this->assertSame($tokens, Invitation::orderBy('id')->pluck('token_hash', 'id')->all());
    }

    public function test_closed_batch_rejects_new_submissions_but_pending_submissions_can_still_be_approved(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, $token, $grant, $allocations] = $this->invitationFixture($batch, $institution);
        $service = app(Registration::class);
        $submission = $service->submitInvitation([...$this->input($institution, $allocations[0]), ...$this->answers()], 'owner', $grant);
        $this->get('/undangan/'.$token);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->where('invitation.accepting', true));
        $this->actingAs($this->admin())->put('/admin/data/batches/'.$batch->id, ['name' => $batch->name, 'lane' => $batch->lane, 'status' => 'closed', 'opens_at' => $batch->opens_at->toIso8601String(), 'closes_at' => $batch->closes_at->toIso8601String()])->assertSessionHasNoErrors();
        $this->get('/admin/undangan-internal')->assertInertia(fn (Assert $p) => $p->where('invitations.0.expired', true));
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->where('invitation.accepting', false));
        $this->post('/reservasi-undangan', [...$this->input($institution, $allocations[0], 2), ...$this->answers()])->assertSessionHasErrors('registration');
        $this->assertSame(1, Reservation::count());
        $ticket = $service->approve($submission->id, $this->reviewer());
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'valid']);
        $this->assertSame(1, Ticket::count());
        $this->get('/tiket/'.$ticket->access_token)->assertOk();
        $invitation->update(['active' => false]);
        $this->assertFalse($invitation->fresh()->active);
    }
}
