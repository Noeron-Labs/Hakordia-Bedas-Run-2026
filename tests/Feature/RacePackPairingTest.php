<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RacePackPairingTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_pairing_binds_browsers_and_requires_laptop_confirmation(): void
    {
        $base = '/petugas/race-pack/pasangan';
        $staff = User::factory()->create(['role' => 'race_pack', 'active' => true]);
        [$institution, , $allocation] = $this->fixture();
        $input = $this->input($institution, $allocation);
        $registration = app(Registration::class);
        $ticket = $this->issue($registration, $registration->reserve($input, 'owner')->id, 'owner', $this->answers());

        $cookie = config('session.cookie');
        $laptop = Str::random(40);
        $phone = Str::random(40);
        $this->actingAs($staff)->withCredentials();
        $this->withCookie($cookie, $laptop);
        $pair = $this->postJson($base)->assertOk()->assertJsonPath('role', 'host')->json();
        $url = $base.'/'.$pair['id'];
        $this->postJson($base.'/gabung', ['code' => $pair['code']])->assertUnprocessable();

        $this->withCookie($cookie, $phone);
        $this->postJson($base.'/gabung', ['code' => $pair['code']])->assertOk()->assertJsonPath('role', 'scanner');
        $scan = $this->postJson($url.'/scan', ['token' => $ticket->qr_token, 'after' => null])
            ->assertOk()->assertJsonPath('waiting', true)->assertJsonMissingPath('preview')->json('scan_id');
        $fields = ['scan_id' => $scan, 'confirmed' => true];
        $this->postJson($url.'/konfirmasi', $fields)->assertForbidden();
        $this->assertDatabaseCount('pickups', 0);

        $this->withCookie($cookie, Str::random(40));
        $this->getJson($url)->assertNotFound();
        $this->postJson($base.'/gabung', ['code' => $pair['code']])->assertConflict();

        $this->withCookie($cookie, $laptop);
        $this->getJson($url)->assertOk()->assertJsonPath('preview.nik', $input['nik']);
        $this->postJson($url.'/konfirmasi', [...$fields, 'scan_id' => (string) Str::uuid()])->assertConflict();
        $this->postJson($url.'/konfirmasi', $fields)->assertOk()->assertJsonPath('waiting', false)
            ->assertJsonPath('preview.pickup.method', 'self');
        $this->postJson($url.'/konfirmasi', $fields)->assertOk();
        $this->assertDatabaseCount('pickups', 1);
        $this->assertSame(1, Audit::where('action', 'race_pack.collected')->count());

        $this->withCookie($cookie, $phone);
        $this->postJson($url.'/scan', ['token' => $ticket->qr_token, 'after' => null])->assertConflict();
        $this->deleteJson($url)->assertOk();
        $this->withCookie($cookie, $laptop);
        $this->getJson($url)->assertNotFound();
    }

    public function test_manual_pickup_is_admin_only_and_uses_the_same_collection_record(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $input = $this->input($institution, $allocation);
        $registration = app(Registration::class);
        $ticket = $this->issue($registration, $registration->reserve($input, 'owner')->id, 'owner', $this->answers());
        $url = '/admin/peserta/'.$ticket->id.'/ambil-race-pack';
        $this->actingAs(User::factory()->create(['role' => 'race_pack', 'active' => true]));
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, ['confirmed' => true])->assertForbidden();

        $this->actingAs($this->admin());
        $this->get('/admin/peserta')->assertInertia(fn (Assert $page) => $page
            ->where('tickets.data.0.can_collect_race_pack', true));
        $this->get($url.'?lane=public&page=2')->assertInertia(fn (Assert $page) => $page
            ->component('RacePack')
            ->where('manual.preview.nik', $input['nik'])
            ->where('manual.confirm_url', $url)
            ->where('manual.back_url', fn (string $back) => str_contains($back, 'lane=public') && str_contains($back, 'page=2'))
            ->missing('manual.preview.qr_token'));
        $this->assertDatabaseCount('pickups', 0);
        $this->postJson($url, ['confirmed' => false])->assertUnprocessable();
        $this->postJson($url, ['confirmed' => true])->assertOk()->assertJsonPath('pickup.method', 'self');
        $this->postJson('/petugas/race-pack/konfirmasi', ['token' => $ticket->qr_token, 'confirmed' => true])->assertOk();
        $this->assertDatabaseCount('pickups', 1);
        $this->assertSame(1, Audit::where('action', 'race_pack.collected')->count());
        $this->get('/admin/peserta')->assertInertia(fn (Assert $page) => $page
            ->where('tickets.data.0.can_collect_race_pack', false));
    }
}
