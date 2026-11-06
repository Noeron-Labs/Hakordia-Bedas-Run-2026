<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Support\EventFixture;
use Tests\TestCase;

class BatchLaneTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_batches_and_allocations_cannot_cross_lanes_and_open_independently(): void
    {
        [$institution, $public, $allocation] = $this->fixture();
        $public->update(['lane' => 'public', 'status' => 'scheduled', 'opens_at' => Registration::time()->addHour()]);
        $internal = Batch::create(['name' => 'Undangan Sintetis Lebih Awal', 'lane' => 'internal', 'status' => 'open', 'opens_at' => Registration::time()->subHour(), 'closes_at' => Registration::time()->addDay()]);
        [$invitation, $token, , $allocations] = $this->invitationFixture($internal, $institution);
        $service = app(Registration::class);
        $this->assertSame('scheduled', $service->options()[0]['state']);
        $this->assertSame('open', $service->options($invitation)[0]['state']);
        $this->actingAs($this->admin());
        $this->post('/admin/data/batches', ['name' => 'Tanpa jalur', 'status' => 'draft', 'opens_at' => '2026-12-01T08:00', 'closes_at' => '2026-12-01T09:00'])->assertSessionHasErrors('lane');
        $this->post('/admin/data/allocations', ['batch_id' => $public->id, 'participant_type_id' => $allocations[0]->participant_type_id, 'activity_id' => 1, 'quota' => 3])->assertSessionHasErrors('registration');
        $this->put('/admin/data/batches/'.$public->id, ['name' => $public->name, 'lane' => 'internal', 'status' => 'scheduled', 'opens_at' => '2026-12-01T08:00', 'closes_at' => '2026-12-01T09:00'])->assertSessionHasErrors('registration');
        $this->post('/admin/undangan', ['name' => 'Salah jalur', 'batch_id' => $public->id, 'max_uses' => 1, 'expires_at' => Registration::time()->addDay()->format('Y-m-d H:i:s'), 'active' => true])->assertSessionHasErrors('registration');
        $this->get('/undangan/'.$token);
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($institution, $allocations[0])])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $service->options()[0]['state']);
    }
}
