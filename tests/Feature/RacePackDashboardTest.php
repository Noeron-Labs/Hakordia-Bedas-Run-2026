<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\EventSetting;
use App\Models\Pickup;
use App\Models\User;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RacePackDashboardTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_summary_counts_only_valid_tickets_active_pickups_and_all_sizes_with_wib_day_boundaries(): void
    {
        [$i, , $a] = $this->fixture();
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M', 'L', 'XL']]);
        $service = app(Registration::class);
        $ops = app(Operations::class);
        $staff = User::factory()->create(['role' => 'race_pack']);
        $tickets = [];
        foreach (['M', 'M', 'XL', 'S'] as $index => $size) {
            $hold = $service->reserve($this->input($i, $a, $index + 1), 'owner-'.$index);
            $tickets[] = $this->issue($service, $hold->id, 'owner-'.$index, [...$this->answers(), 'jersey_size' => $size]);
            $ops->collect($tickets[$index]->qr_token, $staff->id);
        }
        $ops->correct($tickets[2]->id, $this->reviewer()->id, 'Koreksi sintetis');
        $tickets[3]->update(['status' => 'cancelled']);
        $day = Registration::time()->setTimezone('Asia/Jakarta')->startOfDay();
        Pickup::where('ticket_id', $tickets[0]->id)->update(['collected_at' => $day->utc()]);
        Pickup::where('ticket_id', $tickets[1]->id)->update(['collected_at' => $day->subSecond()->utc()]);
        $pending = $service->reserve($this->input($i, $a, 5), 'pending');
        $service->submit($pending->id, 'pending', $this->answers());
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M', 'L']]);
        $this->actingAs($staff)->get('/petugas/race-pack/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $p) => $p->component('RacePackDashboard')->where('summary.total', 3)->where('summary.collected', 2)
                ->where('summary.remaining', 1)->where('summary.today', 1)->where('participants.total', 3)
                ->where('summary.jerseys', [['size' => 'S', 'total' => 0, 'collected' => 0, 'remaining' => 0], ['size' => 'M', 'total' => 2, 'collected' => 2, 'remaining' => 0], ['size' => 'L', 'total' => 0, 'collected' => 0, 'remaining' => 0], ['size' => 'XL', 'total' => 1, 'collected' => 0, 'remaining' => 1]]));
        $this->get('/petugas/race-pack/dashboard?pickup=not_collected')->assertInertia(fn (Assert $p) => $p->where('participants.total', 1)->where('summary.total', 3)->where('summary.collected', 2));
        $this->get('/petugas/race-pack/dashboard?lane=internal')->assertInertia(fn (Assert $p) => $p->where('participants.total', 0)->where('summary.total', 0));
    }

    public function test_jerseys_are_separated_by_registration_lane_including_inclusive_series_and_scope_filters(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M', 'L', 'XL']]);
        [, , $grant, $internal] = $this->invitationFixture($batch, $institution, 4);
        $service = app(Registration::class);
        $ops = app(Operations::class);
        $staff = User::factory()->create(['role' => 'race_pack']);
        $hold = $service->reserve($this->input($institution, $public), 'public');
        $ticket = $this->issue($service, $hold->id, 'public', $this->answers());
        $ops->collect($ticket->qr_token, $staff->id);
        foreach ([['XL', false, 0], ['M', true, 1], ['M', false, 0]] as $index => [$size, $disabled, $category]) {
            $owner = 'invited-'.$index;
            $hold = $service->reserve([...$this->input($institution, $internal[$category], $index + 2), 'is_disabled' => $disabled], $owner, $grant);
            $ticket = $this->issue($service, $hold->id, $owner, [...$this->answers(), 'jersey_size' => $size, 'is_disabled' => $disabled]);
            if ($disabled) {
                $this->assertSame('inclusive', $ticket->bib_lane);
            }
            if ($index > 0) {
                $ops->collect($ticket->qr_token, $staff->id);
            }
            if ($index === 2) {
                $ops->correct($ticket->id, $this->reviewer()->id, 'Koreksi sintetis');
            }
        }
        EventSetting::findOrFail(1)->update(['jersey_sizes' => ['S', 'M', 'L']]);
        $this->actingAs($staff)->get('/petugas/race-pack/dashboard')->assertInertia(fn (Assert $p) => $p
            ->where('summary.total', 4)->where('summary.collected', 2)->has('summary.jersey_groups', 2)
            ->where('summary.jersey_groups.0.lane', 'public')->where('summary.jersey_groups.0.label', 'Umum')
            ->where('summary.jersey_groups.0.total', 1)
            ->where('summary.jersey_groups.0.jerseys', [['size' => 'S', 'total' => 0, 'collected' => 0, 'remaining' => 0], ['size' => 'M', 'total' => 1, 'collected' => 1, 'remaining' => 0], ['size' => 'L', 'total' => 0, 'collected' => 0, 'remaining' => 0], ['size' => 'XL', 'total' => 0, 'collected' => 0, 'remaining' => 0]])
            ->where('summary.jersey_groups.1.lane', 'internal')->where('summary.jersey_groups.1.label', 'Undangan')
            ->where('summary.jersey_groups.1.total', 3)
            ->where('summary.jersey_groups.1.jerseys', [['size' => 'S', 'total' => 0, 'collected' => 0, 'remaining' => 0], ['size' => 'M', 'total' => 2, 'collected' => 1, 'remaining' => 1], ['size' => 'L', 'total' => 0, 'collected' => 0, 'remaining' => 0], ['size' => 'XL', 'total' => 1, 'collected' => 0, 'remaining' => 1]]));
        $this->get('/petugas/race-pack/dashboard?lane=internal')->assertInertia(fn (Assert $p) => $p
            ->where('summary.total', 3)->has('summary.jersey_groups', 1)->where('summary.jersey_groups.0.label', 'Undangan')->where('summary.jersey_groups.0.total', 3));
        $this->get('/petugas/race-pack/dashboard?batch='.$batch->id.'&activity=2')->assertInertia(fn (Assert $p) => $p
            ->where('summary.total', 1)->where('summary.collected', 1)
            ->where('summary.jersey_groups.0.total', 0)->where('summary.jersey_groups.1.total', 1));
        $this->get('/petugas/race-pack/dashboard?lane=public&activity=2')->assertInertia(fn (Assert $p) => $p
            ->where('summary.total', 0)->has('summary.jersey_groups', 1)->where('summary.jersey_groups.0.label', 'Umum')->where('summary.jersey_groups.0.total', 0));
    }

    public function test_list_is_minimal_and_detail_reveals_only_operational_receiver_fields_with_audit(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $hold = $s->reserve($this->input($i, $a), 'owner');
        $ticket = $this->issue($s, $hold->id, 'owner', [...$this->answers(), 'medical_history' => 'Kesehatan sintetis privat']);
        $staff = User::factory()->create(['role' => 'race_pack']);
        $other = User::factory()->create(['role' => 'race_pack']);
        app(Operations::class)->collect($ticket->qr_token, $staff->id, ['collection_method' => 'representative', 'representative_name' => 'Wakil Sintetis', 'representative_whatsapp' => '081234567899', 'representative_note' => 'Catatan sintetis']);
        $this->actingAs($staff)->get('/petugas/race-pack/dashboard?staff=me&method=representative')->assertInertia(fn (Assert $p) => $p
            ->where('participants.total', 1)->has('participants.data.0', 12)->where('participants.data.0.receiver_name', 'Wakil Sintetis')
            ->missing('participants.data.0.nik')->missing('participants.data.0.private_data')->missing('participants.data.0.representative_cipher')
            ->missing('participants.data.0.representative_whatsapp')->missing('participants.data.0.note')->missing('participants.data.0.qr_token')->missing('participants.data.0.medical_history'));
        $this->actingAs($other)->get('/petugas/race-pack/dashboard?staff=me')->assertInertia(fn (Assert $p) => $p->where('participants.total', 0)->where('summary.total', 1));
        $url = '/petugas/race-pack/peserta/'.$ticket->id.'?lane=public&pickup=collected&page=2';
        $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('RacePackDetail')->where('participant.representative_whatsapp', '081234567899')
            ->where('participant.note', 'Catatan sintetis')->where('participant.institution_name', 'Umum/Perorangan')
            ->missing('participant.nik')->missing('participant.address')->missing('participant.medical_history')->missing('participant.qr_token')
            ->where('back_url', '/petugas/race-pack/dashboard?lane=public&pickup=collected&page=2'));
        $this->assertDatabaseHas('audits', ['action' => 'race_pack.viewed', 'subject' => $ticket->id, 'user_id' => $other->id]);
        $this->assertSame(1, Audit::where('action', 'race_pack.viewed')->count());
        foreach (['lane=unknown', 'method=invalid', 'pickup=invalid', 'staff=other', 'q='.str_repeat('x', 151), 'batch=999999'] as $query) {
            $this->getJson('/petugas/race-pack/dashboard?'.$query)->assertUnprocessable();
        }
    }

    public function test_dashboard_and_detail_require_active_authorized_staff_and_do_not_allow_pickup_corrections(): void
    {
        $dashboard = '/petugas/race-pack/dashboard';
        $detail = '/petugas/race-pack/peserta/'.Str::uuid();
        $this->get($dashboard)->assertRedirect('/masuk');
        $this->get($detail)->assertRedirect('/masuk');
        foreach ([['role' => 'booth', 'active' => true], ['role' => 'race_pack', 'active' => false]] as $attributes) {
            $this->actingAs(User::factory()->create($attributes))->get($dashboard)->assertForbidden();
            $this->get($detail)->assertForbidden();
        }
        $staff = User::factory()->create(['role' => 'race_pack']);
        $this->actingAs($staff)->get('/panel')->assertRedirect($dashboard);
        $this->get($detail)->assertNotFound();
        $this->postJson('/admin/race-pack/'.Str::uuid().'/koreksi', ['reason' => 'Koreksi sintetis'])->assertForbidden();
        $this->actingAs($this->admin())->get($dashboard)->assertOk();
    }
}
