<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Booth;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\BibNumbers;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class InvitationCancellationTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    private function invited(bool $pair = false, bool $personal = false): array
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 3);
        if ($personal) {
            $invitation->update(['draft_data' => ['name' => 'Peserta Uji Sintetis']]);
        }
        $allocation = $allocations[1];
        $service = app(Registration::class);
        $input = [...$this->input($institution, $allocation), ...$this->answers(), 'is_disabled' => $pair, 'has_companion' => $pair];
        if ($pair) {
            $input['companion'] = [...$this->answers(), 'nik' => str_pad('2', 16, '0', STR_PAD_LEFT), 'whatsapp' => '081234567892'];
        }
        $submission = $service->submitInvitation($input, 'owner', $grant);
        $ticket = $service->approve($submission->id, $this->reviewer());

        return [$ticket, $allocation, $invitation, $grant, $input];
    }

    private function cancel(Ticket $ticket): string
    {
        return '/admin/peserta/'.$ticket->id.'/batalkan';
    }

    private function cancellation(): array
    {
        return ['confirmed' => true, 'reason' => 'Peserta mengundurkan diri (sintetis)'];
    }

    public function test_admin_cancels_whole_package_once_restores_capacity_and_preserves_bibs_and_history(): void
    {
        [$ticket, $allocation, $invitation, $grant, $input] = $this->invited(true);
        $service = app(Registration::class);
        $members = $ticket->package()->get();
        $before = DB::table('bib_numbers')->orderBy('bib')->get()->toJson();
        $child = $members->firstWhere('id', '!=', $ticket->id);
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/detail-peserta/'.$child->id.'?lane=internal&page=2')->assertInertia(fn (Assert $p) => $p
            ->where('cancellation.count', 2)->where('cancellation.collected', false)->where('cancellation.cancelled', false));
        $this->post($this->cancel($child).'?lane=internal&page=2', $this->cancellation())->assertRedirect('/admin/detail-peserta/'.$child->id.'?lane=internal&page=2')->assertSessionHasNoErrors();
        $this->post($this->cancel($ticket), $this->cancellation())->assertSessionHasNoErrors();
        $this->assertSame(2, Ticket::where('status', 'cancelled')->count());
        $this->assertSame(2, Audit::where('action', 'ticket.cancelled')->where('user_id', $admin->id)->count());
        $this->assertSame(2, Submission::where('status', 'valid')->count());
        $this->assertSame(2, Reservation::where('status', 'converted')->count());
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 0, 'available' => 20], $service->counts($allocation));
        $this->assertSame(3, $invitation->fresh()->counts(Registration::time())['available']);
        $option = collect($service->options($invitation))->firstWhere('id', $allocation->id);
        $this->assertSame(20, $option['available']);
        $service->expire();
        $this->assertSame($before, DB::table('bib_numbers')->orderBy('bib')->get()->toJson());
        $this->assertNotContains(1, app(BibNumbers::class)->available('inclusive'));
        $this->assertNotContains(2, app(BibNumbers::class)->available('inclusive'));
        $this->get('/admin/detail-peserta/'.$ticket->id)->assertInertia(fn (Assert $p) => $p->where('cancellation.cancelled', true)
            ->where('cancellation.reason', $this->cancellation()['reason'])->where('cancellation.actor', $admin->name)->where('participant.ticket_status', 'Tidak berlaku'));
        $this->assertSame($ticket->id, $service->approve(Submission::where('reservation_id', $ticket->reservation_id)->value('id'), $admin)->id);
        $this->assertSame(0, Ticket::where('status', 'valid')->count());
        $this->withSession(['registration_owner' => 'owner'])->get('/pendaftaran/'.Submission::where('reservation_id', $ticket->reservation_id)->value('id'))
            ->assertInertia(fn (Assert $p) => $p->where('submission.cancelled', true)->where('ticket_url', null)->where('members.0.qr_url', null)->where('members.1.ticket_url', null));
    }

    public function test_cancelled_qr_download_lookup_and_booth_are_unusable(): void
    {
        [$ticket] = $this->invited(true);
        $admin = $this->admin();
        $ops = app(Operations::class);
        $booth = Booth::create(['name' => 'Booth sintetis', 'display_token' => str_repeat('a', 64), 'display_hash' => hash('sha256', str_repeat('a', 64))]);
        $ops->scanBooth($booth->id, $ticket->qr_token, (string) Str::uuid(), $admin->id);
        $this->actingAs($admin)->post($this->cancel($ticket), $this->cancellation())->assertSessionHasNoErrors();
        foreach ($ticket->package()->get() as $member) {
            $this->postJson('/petugas/race-pack/scan', ['token' => $member->qr_token])->assertUnprocessable();
            $this->postJson('/petugas/race-pack/konfirmasi', ['token' => $member->qr_token, 'confirmed' => true])->assertUnprocessable();
            $this->postJson('/petugas/booth/'.$booth->id.'/antrean', ['token' => $member->qr_token, 'request_key' => (string) Str::uuid()])->assertUnprocessable();
            $this->get('/tiket/'.$member->access_token.'/qr')->assertNotFound();
            $this->get('/tiket/'.$member->access_token.'/gambar')->assertNotFound();
            $this->get('/tiket/'.$member->access_token.'/unduh')->assertNotFound();
            $this->get('/tiket/'.$member->access_token)->assertInertia(fn (Assert $p) => $p->where('ticket.status', 'cancelled')->where('qr_code', null));
        }
        $this->getJson('/display/'.str_repeat('a', 64).'/state')->assertOk()->assertExactJson(['current' => null]);
        $this->getJson('/petugas/booth/'.$booth->id.'/state')->assertOk()->assertJsonPath('current', null)->assertJsonCount(0, 'entries');
        $ops->control($booth->id, 'next', null, $admin->id);
        $this->assertNull($booth->fresh()->current_ticket_id);
        $this->post('/cek-tiket', ['nik' => str_pad('1', 16, '0', STR_PAD_LEFT)])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.status', 'rejected')->missing('result.access')->missing('result.qr_code')->missing('result.companion')->missing('result.reason.reason'));
    }

    public function test_pickup_of_either_member_blocks_entire_package_even_after_pickup_correction(): void
    {
        [$ticket, $allocation] = $this->invited(true);
        $child = $ticket->package()->where('id', '!=', $ticket->id)->sole();
        $admin = $this->admin();
        app(Operations::class)->collect($child->qr_token, $admin->id);
        $this->actingAs($admin)->postJson($this->cancel($ticket), $this->cancellation())->assertUnprocessable()->assertJsonValidationErrors('registration');
        app(Operations::class)->correct($child->id, $admin->id, 'Koreksi pengambilan sintetis');
        $this->postJson($this->cancel($child), $this->cancellation())->assertUnprocessable();
        $this->assertSame(2, Ticket::where('status', 'valid')->count());
        $this->assertSame(18, app(Registration::class)->counts($allocation)['available']);
        $this->assertSame(0, Audit::where('action', 'ticket.cancelled')->count());
        $this->get('/admin/detail-peserta/'.$ticket->id)->assertInertia(fn (Assert $p) => $p->where('cancellation.collected', true));
    }

    public function test_only_active_admin_can_cancel_with_reason_and_confirmation(): void
    {
        [$ticket] = $this->invited();
        $url = $this->cancel($ticket);
        $this->post($url, $this->cancellation())->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->post($url, $this->cancellation())->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))->post($url, $this->cancellation())->assertForbidden();
        $this->actingAs($this->admin());
        foreach ([['confirmed' => true], ['reason' => 'Alasan sintetis'], ['reason' => '     ', 'confirmed' => true], ['reason' => str_repeat('a', 1001), 'confirmed' => true]] as $data) {
            $this->postJson($url, $data)->assertUnprocessable();
        }
        $reservation = app(Registration::class)->reserve($this->input(Institution::first(), Allocation::where('lane', 'public')->first(), 9), 'public-owner');
        $public = $this->issue(app(Registration::class), $reservation->id, 'public-owner', $this->answers());
        $this->assertSame('valid', $public->fresh()->status);
        $this->assertSame('valid', $ticket->fresh()->status);
        $this->get('/admin/detail-peserta/'.$public->id)->assertInertia(fn (Assert $p) => $p->where('cancellation.count', 1)->where('cancellation.cancelled', false));
    }

    public function test_public_cancellation_restores_last_slot_once_preserves_bib_and_disables_qr(): void
    {
        [$institution, , $allocation] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $ticket = $this->issue($service, $hold->id, 'owner', $this->answers());
        $before = DB::table('bib_numbers')->orderBy('bib')->get()->toJson();
        $this->assertSame(0, $service->counts($allocation)['available']);
        $this->actingAs($this->admin());
        foreach ([1, 2] as $attempt) {
            $this->post($this->cancel($ticket).'?lane=public&page=2', $this->cancellation())
                ->assertSessionHasNoErrors()->assertRedirect('/admin/detail-peserta/'.$ticket->id.'?lane=public&page=2');
            $this->assertSame(1, $service->counts($allocation)['available']);
        }
        $this->assertSame(1, Audit::where('action', 'ticket.cancelled')->count());
        $this->assertSame('cancelled', $ticket->fresh()->status);
        $service->expire();
        $this->assertSame($before, DB::table('bib_numbers')->orderBy('bib')->get()->toJson());
        $this->assertSame('converted', $hold->fresh()->status);
        $this->get('/admin/detail-peserta/'.$ticket->id)->assertInertia(fn (Assert $p) => $p->where('cancellation.cancelled', true));
        $this->postJson('/petugas/race-pack/scan', ['token' => $ticket->qr_token])->assertUnprocessable();
        $this->postJson('/petugas/race-pack/konfirmasi', ['token' => $ticket->qr_token, 'confirmed' => true])->assertUnprocessable();
        $this->get('/tiket/'.$ticket->access_token.'/qr')->assertNotFound();
        $this->get('/tiket/'.$ticket->access_token.'/gambar')->assertNotFound();
        $this->get('/tiket/'.$ticket->access_token.'/unduh')->assertNotFound();
        $replacement = $service->reserve($this->input($institution, $allocation, 2), 'replacement');
        $this->assertSame(0, $service->counts($allocation)['available']);
        $this->assertDatabaseHas('bib_numbers', ['reservation_id' => $replacement->id]);
        $this->assertNotContains(1, app(BibNumbers::class)->available('public'));
    }

    public function test_public_pickup_blocks_cancellation_even_after_correction(): void
    {
        [$institution, , $allocation] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $ticket = $this->issue($service, $hold->id, 'owner', $this->answers());
        $admin = $this->admin();
        $this->actingAs($admin);
        app(Operations::class)->collect($ticket->qr_token, $admin->id);
        $this->postJson($this->cancel($ticket), $this->cancellation())->assertUnprocessable()->assertJsonValidationErrors('registration');
        app(Operations::class)->correct($ticket->id, $admin->id, 'Koreksi pengambilan sintetis');
        $this->postJson($this->cancel($ticket), $this->cancellation())->assertUnprocessable()->assertJsonValidationErrors('registration');
        $this->assertSame('valid', $ticket->fresh()->status);
        $this->assertSame(0, $service->counts($allocation)['available']);
        $this->assertSame(0, Audit::where('action', 'ticket.cancelled')->count());
        $this->get('/admin/detail-peserta/'.$ticket->id)->assertInertia(fn (Assert $p) => $p->where('cancellation.collected', true));
    }

    public function test_personal_link_stays_consumed_and_legacy_issued_ticket_can_cancel_without_submission(): void
    {
        [$ticket, $allocation, $invitation] = $this->invited(false, true);
        Submission::where('reservation_id', $ticket->reservation_id)->delete();
        $this->actingAs($this->admin())->post($this->cancel($ticket), $this->cancellation())->assertSessionHasNoErrors();
        $this->assertSame(0, $invitation->fresh()->counts(Registration::time())['available']);
        $this->assertSame(20, app(Registration::class)->counts($allocation)['available']);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'cancelled', 'bib' => $ticket->bib]);
    }
}
