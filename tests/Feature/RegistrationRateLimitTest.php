<?php

namespace Tests\Feature;

use App\Models\Submission;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RegistrationRateLimitTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_distinct_participants_on_shared_ip_can_confirm_without_sharing_session_limit(): void
    {
        [$institution, , $allocation] = $this->fixture(70);
        $service = app(Registration::class);
        for ($number = 1; $number <= 65; $number++) {
            $owner = 'synthetic-shared-network-'.$number;
            $hold = $service->reserve($this->input($institution, $allocation, $number), $owner);
            $this->app['session']->invalidate();
            $this->withSession(['registration_owner' => $owner])
                ->postJson('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())
                ->assertRedirect('/pendaftaran/'.Submission::where('reservation_id', $hold->id)->value('id'));
        }
        $this->assertSame(65, Submission::count());
    }

    public function test_one_session_cannot_flood_confirmation_using_different_ids(): void
    {
        $this->fixture();
        $this->withSession(['registration_owner' => 'synthetic-spam-session']);
        $this->withCredentials();
        $this->withCookie(config('session.cookie'), $this->app['session']->getId());
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->postJson('/reservasi/'.fake()->uuid().'/konfirmasi', [])->assertNotFound();
        }
        $this->postJson('/reservasi/'.fake()->uuid().'/konfirmasi', [])->assertStatus(429);
        $this->assertSame(0, Submission::count());
    }

    public function test_shared_network_can_load_addresses_for_distinct_participants(): void
    {
        $this->fixture();
        config(['services.emsifa.cache_store' => 'array']);
        for ($participant = 0; $participant < 65; $participant++) {
            $this->app['session']->invalidate();
            foreach (['provinces', 'regencies/32', 'districts/32.73', 'villages/32.73.01'] as $path) {
                $this->getJson('/wilayah/'.$path)->assertOk();
            }
        }
    }

    public function test_one_session_cannot_flood_region_lists(): void
    {
        $this->fixture();
        config(['services.emsifa.cache_store' => 'array']);
        $this->withSession(['registration_owner' => 'synthetic-region-session']);
        $this->withCredentials();
        $this->withCookie(config('session.cookie'), $this->app['session']->getId());
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/wilayah/provinces')->assertOk();
        }
        $this->getJson('/wilayah/provinces')->assertStatus(429);
    }
}
