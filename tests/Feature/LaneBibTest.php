<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class LaneBibTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    private function draftData(Allocation $allocation, int $number = 1, int $nik = 10): array
    {
        $institution = Institution::firstOrCreate(['name' => 'Instansi Undangan Sintetis'], ['active' => true]);

        return ['institution_id' => $institution->id, 'batch_id' => $allocation->batch_id, 'name' => 'Peserta Undangan Sintetis', 'institution_name' => 'Instansi Undangan Sintetis', 'number' => $number];
    }

    public function test_public_and_invitation_use_independent_four_digit_series_and_text_institutions(): void
    {
        [$i, $batch, $a] = $this->fixture();
        [, $token, $grant, $allocations] = $this->invitationFixture($batch);
        $this->get('/daftar')->assertInertia(fn (Assert $p) => $p->has('institutions', 0)->where('public_institution.name', 'Umum/Perorangan'));
        $this->post('/reservasi', [...$this->input($i, $a), 'institution_name' => 'Nama palsu'])->assertSessionHasNoErrors();
        $public = Reservation::sole();
        $this->assertNull($public->institution_id);
        $this->assertSame('Umum/Perorangan', $public->institution_name);
        $service = app(Registration::class);
        $this->assertSame('520001', $this->issue($service, $public->id, session('registration_owner'), $this->answers())->bib);
        foreach (['Instansi A Sintetis', 'Instansi B Sintetis'] as $n => $name) {
            $selected = Institution::create(['name' => $name, 'active' => true]);
            $hold = $service->reserve([...$this->input($i, $allocations[$n], $n + 2), 'institution_id' => $selected->id, 'institution_name' => 'Nama kiriman diabaikan'], 'owner'.$n, $grant);
            $ticket = $this->issue($service, $hold->id, 'owner'.$n, $this->answers());
            $this->assertSame('53000'.($n + 1), $ticket->bib);
            $this->assertSame($name, $ticket->institution_name);
        }
        $this->assertSame(0, $i->fresh()->last_bib);
    }

    public function test_special_bib_skips_automatic_numbers_and_draft_recipient_gets_it_after_other_people_register(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch);
        $data = $this->draftData($allocations[0]);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', $data)->assertSessionHasNoErrors()->assertRedirect('/admin/undangan-peserta');
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'invitation_id' => $draft->id, 'reservation_id' => null]);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('reservations', 0);
        $this->assertSame(20, app(Registration::class)->counts($allocations[0])['available']);
        $this->assertStringNotContainsString('0000000000000010', DB::table('invitations')->where('id', $draft->id)->value('draft_data'));
        $this->get('/admin/undangan-peserta')->assertInertia(fn (Assert $p) => $p->has('drafts', 1)->missing('drafts.0.draft_data')->missing('drafts.0.draft_identity_id')->missing('drafts.0.nik'));
        $service = app(Registration::class);
        $other = $service->reserve([...$this->input($i, $allocations[1]), 'institution_name' => 'Instansi Lain Sintetis'], 'other', $grant);
        $this->assertSame('530002', $this->issue($service, $other->id, 'other', $this->answers())->bib);
        $this->get('/undangan/'.$draft->fresh()->token)->assertRedirect('/daftar-undangan');
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->has('options', 3)->missing('draft.nik')->where('draft.name', $data['name'])->where('invitation.institution_name', $data['institution_name']));
        $this->legacyInvitationHold(['allocation_id' => $allocations[0]->id, 'nik' => '0000000000000010', 'whatsapp' => '081234567890', 'institution_name' => 'Diabaikan'])->assertSessionHasNoErrors();
        $hold = Reservation::where('invitation_id', $draft->id)->sole();
        $this->assertSame($data['institution_name'], $hold->institution_name);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', [...$this->answers(), 'consent' => false])->assertSessionHasErrors('consent');
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->put('/admin/undangan-peserta/'.$draft->id, [...$data, 'number' => 10])->assertSessionHasErrors('registration');
        $this->post('/admin/undangan-peserta/'.$draft->id.'/batalkan')->assertSessionHasErrors('registration');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => $hold->id, 'invitation_id' => $draft->id]);
        $ticket = $this->approveSubmitted($hold->id);
        $this->assertSame('530001', $ticket->bib);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertRedirect('/tiket/'.$ticket->access_token);
        $this->assertDatabaseCount('tickets', 2);
        $this->post('/admin/undangan-peserta/'.$draft->id.'/batalkan')->assertSessionHasErrors('registration');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => $hold->id]);
        $this->get('/tiket/'.$ticket->access_token.'/qr')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_duplicate_number_private_admin_input_and_forged_batch_are_rejected(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $this->actingAs($this->admin());
        $data = $this->draftData($allocations[0]);
        $this->post('/admin/undangan-peserta', $data)->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $this->assertNull($draft->draft_identity_id);
        $this->assertNull($draft->allocation_id);
        $this->assertDatabaseCount('identities', 0);
        $this->post('/admin/undangan-peserta', $data)->assertSessionHasErrors('registration');
        $this->post('/admin/undangan-peserta', [...$data, 'number' => 2, 'nik' => '0000000000000010', 'whatsapp' => '081234567890'])->assertSessionHasErrors(['nik', 'whatsapp']);
        $this->assertSame(1, Invitation::whereNotNull('draft_data')->count());
        $this->get('/undangan/'.$draft->fresh()->token);
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[1], 11)])->assertSessionHasNoErrors();
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[0], 12)])->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('reservations', 1);
        $other = $batch->replicate();
        $other->name = 'Batch lain';
        $other->save();
        $forged = $allocations[0]->replicate();
        $forged->batch_id = $other->id;
        $forged->save();
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $forged, 13)])->assertSessionHasErrors('registration');
    }

    public function test_expiry_and_cancel_release_automatic_numbers_but_preserve_special_booking(): void
    {
        [$i, $batch, $a] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', $data = $this->draftData($allocations[0]))->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $service = app(Registration::class);
        $grant = ['id' => $draft->id, 'token_hash' => $draft->token_hash];
        $input = ['allocation_id' => $allocations[0]->id, 'nik' => '0000000000000010', 'whatsapp' => '081234567890'];
        $hold = $service->reserve($input, 'special', $grant);
        $hold->update(['expires_at' => Registration::time()->subSecond()]);
        $service->expire();
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => null]);
        $hold = $service->reserve($input, 'special', $grant);
        $service->cancel($hold->id, 'special');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'reservation_id' => null]);
        $public = $service->reserve($this->input($i, $a), 'public');
        $service->cancel($public->id, 'public');
        $this->assertDatabaseMissing('bib_numbers', ['bib' => '520001']);
        $this->post('/admin/undangan-peserta/'.$draft->id.'/batalkan')->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('bib_numbers', ['bib' => '530001']);
        $this->assertFalse($draft->fresh()->active);
        $this->assertTrue(Audit::where('action', 'invitation.draft.cancelled')->exists());
    }

    public function test_prefixes_validate_preserve_zeros_and_lock_after_booking_or_reservation(): void
    {
        [$i, $batch, $a] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $this->actingAs($this->admin());
        $this->put('/admin/bib-prefix', ['public' => '05', 'internal' => '05', 'inclusive' => '7'])->assertSessionHasErrors('internal');
        $this->put('/admin/bib-prefix', ['public' => '53', 'internal' => '52', 'inclusive' => '7'])->assertSessionHasNoErrors();
        $this->put('/admin/bib-prefix', ['public' => '05', 'internal' => '06', 'inclusive' => '7'])->assertSessionHasNoErrors();
        $this->post('/admin/undangan-peserta', $this->draftData($allocations[0]))->assertSessionHasNoErrors();
        $this->put('/admin/bib-prefix', ['public' => '05', 'internal' => '07', 'inclusive' => '7'])->assertSessionHasErrors('registration');
        $hold = app(Registration::class)->reserve($this->input($i, $a), 'owner');
        $this->assertSame('050001', $this->issue(app(Registration::class), $hold->id, 'owner', $this->answers())->bib);
        $this->put('/admin/bib-prefix', ['public' => '08', 'internal' => '06', 'inclusive' => '7'])->assertSessionHasErrors('registration');
    }

    public function test_sensitive_draft_endpoints_require_active_admin_and_revoked_links_do_not_expose_prefill(): void
    {
        [, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $data = $this->draftData($allocations[0]);
        $this->post('/admin/undangan-peserta', $data)->assertRedirect('/masuk');
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', $data)->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/admin/undangan-peserta/'.$draft->id)->assertForbidden();
            $this->put('/admin/bib-prefix', ['public' => '52', 'internal' => '53', 'inclusive' => '7'])->assertForbidden();
        }
        $this->actingAs($this->admin())->getJson('/admin/undangan-peserta/'.$draft->id)->assertOk()->assertJsonMissingPath('data.nik')->assertJsonPath('data.name', $data['name'])->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/undangan/'.$draft->fresh()->token);
        $draft->update(['active' => false]);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->where('draft', null)->where('invitation.accepting', false));
    }

    public function test_old_issued_bib_and_active_hold_are_preserved_and_new_allocator_skips_collisions(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $institution->update(['prefix' => '520']);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'legacy');
        $this->markLegacy($hold, $institution);
        $expiry = $hold->expires_at;
        $legacy = $this->issue($service, $hold->id, 'legacy', $this->answers());
        $this->assertSame('520001', $legacy->bib);
        $qr = $legacy->qr_token;
        $new = $service->reserve($this->input($institution, $allocation, 2), 'new');
        $this->assertSame('520002', $this->issue($service, $new->id, 'new', $this->answers())->bib);
        $this->assertSame($legacy->id, $this->issue($service, $hold->id, 'legacy', $this->answers())->id);
        $this->assertSame($qr, $legacy->fresh()->qr_token);
        $this->assertTrue($expiry->equalTo($hold->fresh()->expires_at));
    }

    public function test_numbering_continues_past_999_and_admin_revisions_cannot_take_issued_or_held_bibs(): void
    {
        [$institution, $batch, $allocation] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $this->occupyBibs('public', 999);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $this->assertSame('521000', $this->issue($service, $hold->id, 'owner', $this->answers())->bib);
        $this->actingAs($this->admin());
        $data = $this->draftData($allocations[0]);
        $this->post('/admin/undangan-peserta', $data)->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $this->put('/admin/undangan-peserta/'.$draft->id, [...$data, 'number' => 10])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('bib_numbers', ['bib' => '530001']);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530010']);
        $this->get('/undangan/'.$draft->fresh()->token);
        $this->legacyInvitationHold(['allocation_id' => $allocations[0]->id, 'nik' => '0000000000000010', 'whatsapp' => '081234567890'])->assertSessionHasNoErrors();
        $this->put('/admin/undangan-peserta/'.$draft->id, [...$data, 'number' => 11])->assertSessionHasErrors('registration');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530010', 'invitation_id' => $draft->id]);
    }

    public function test_revision_after_hold_expiry_revokes_old_link_and_cancelled_draft_can_be_reactivated(): void
    {
        [$institution, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', $data = $this->draftData($allocations[0]))->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $oldToken = $draft->token;
        $hold = app(Registration::class)->reserve(['nik' => '0000000000000010', 'whatsapp' => '081234567890', 'allocation_id' => $allocations[0]->id], 'owner', ['id' => $draft->id, 'token_hash' => $draft->token_hash]);
        $hold->update(['expires_at' => Registration::time()->subSecond()]);
        $this->post('/admin/undangan-peserta/'.$draft->id.'/batalkan')->assertSessionHasNoErrors();
        $this->put('/admin/undangan-peserta/'.$draft->id, [...$data, 'number' => 2])->assertSessionHasNoErrors();
        $this->assertTrue($draft->fresh()->active);
        $this->get('/undangan/'.$oldToken);
        $this->get('/daftar-undangan')->assertInertia(fn (Assert $p) => $p->where('draft', null)->where('invitation.accepting', false));
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530002', 'invitation_id' => $draft->id]);
    }
}
