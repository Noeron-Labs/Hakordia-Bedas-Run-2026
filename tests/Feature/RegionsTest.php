<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RegionsTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_region_lists_use_emsifa_and_cache_only_id_and_name_for_the_browser(): void
    {
        $this->fakeRegions();
        foreach (['provinces', 'regencies/32', 'districts/32.73', 'villages/32.73.01'] as $path) {
            $this->getJson('/wilayah/'.$path)->assertOk()->assertJsonStructure(['data' => [['id', 'name']]]);
            $this->getJson('/wilayah/'.$path)->assertOk();
        }
        Http::assertSentCount(4);
        $this->getJson('/wilayah/regencies/invalid')->assertNotFound();
        $this->getJson('/wilayah/villages/32.73.01.1001')->assertNotFound();
        $this->getJson('/wilayah/provinces/32')->assertNotFound();
    }

    public function test_upstream_failure_or_malformed_data_returns_retryable_error_without_caching_it(): void
    {
        Http::fake(['*' => Http::sequence()->pushStatus(503)->push(['data' => [['bad' => 'format']]])->push(['data' => [['id' => '32', 'name' => 'Jawa Barat']]])]);
        $this->getJson('/wilayah/provinces')->assertStatus(503);
        $this->getJson('/wilayah/provinces')->assertStatus(503);
        $this->getJson('/wilayah/provinces')->assertOk()->assertJsonPath('data.0.id', '32');
    }

    public function test_gender_and_region_hierarchy_are_required_and_stored_encrypted_as_canonical_names(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $this->post('/reservasi', $this->input($institution, $allocation))->assertSessionHasNoErrors();
        $id = Reservation::sole()->id;
        foreach ([['gender' => ''], ['gender' => 'invalid'], ['province_id' => '31'], ['regency_id' => '32.04'], ['district_id' => '32.73.02'], ['village_id' => '../secret']] as $invalid) {
            $this->from('/')->post('/reservasi/'.$id.'/konfirmasi', [...$this->answers(), ...$invalid])
                ->assertRedirect('/daftar')->assertSessionHasErrors(array_keys($invalid));
            $this->assertDatabaseCount('tickets', 0);
        }
        $this->post('/reservasi/'.$id.'/konfirmasi', [...$this->answers(), 'province' => 'Nama palsu'])->assertSessionHasNoErrors();
        $ticket = $this->approveSubmitted($id);
        $this->assertSame('Laki-laki', $ticket->private_data['gender']);
        $this->assertSame('Jawa Barat', $ticket->private_data['province']);
        $this->assertSame('Kota Bandung', $ticket->private_data['regency']);
        $this->assertSame('Sukarasa', $ticket->private_data['village']);
        $this->assertStringNotContainsString('Sukarasa', DB::table('tickets')->value('private_data'));
        $this->get('/tiket/'.$ticket->access_token)->assertOk()->assertDontSee('Sukarasa')->assertDontSee('Laki-laki');
        Http::fake(['*' => Http::response([], 503)]);
        $this->post('/reservasi/'.$id.'/konfirmasi', [])->assertRedirect('/tiket/'.$ticket->access_token);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_invitation_uses_same_fields_and_draft_new_data_is_optional(): void
    {
        [$institution, $batch] = $this->fixture();
        [, $token, , $allocations] = $this->invitationFixture($batch);
        $this->get('/undangan/'.$token);
        $this->from('/')->post('/reservasi-undangan', [...$this->input($institution, $allocations[0]), ...$this->answers(), 'gender' => ''])
            ->assertRedirect('/daftar-undangan')->assertSessionHasErrors('gender');
        $this->assertDatabaseCount('reservations', 0);
        $this->post('/reservasi-undangan', [...$this->input($institution, $allocations[0]), ...$this->answers(), 'gender' => 'Perempuan'])->assertSessionHasNoErrors();
        $id = Reservation::sole()->id;
        $this->approveSubmitted($id);
        $this->assertSame('Perempuan', Ticket::sole()->private_data['gender']);
        $this->assertSame('Sukasari', Ticket::sole()->private_data['district']);
    }
}
