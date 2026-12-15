<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Allocation;
use App\Models\Batch;
use App\Models\ParticipantType;
use App\Models\Reservation;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class CountdownTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_future_batch_is_scheduled_on_both_pages_and_cannot_reserve_early(): void
    {
        [$institution, $batch, $allocation] = $this->fixture();
        $batch->update(['status' => 'scheduled', 'opens_at' => Registration::time()->addHour(), 'closes_at' => Registration::time()->addHours(2)]);
        foreach (['/', '/daftar'] as $path) {
            $this->get($path)->assertInertia(fn (Assert $page) => $page
                ->has('options', 1)->where('options.0.state', 'scheduled')
                ->where('options.0.opens_at', $batch->fresh()->opens_at->toIso8601String())->has('server_time'));
        }
        $this->post('/reservasi', $this->input($institution, $allocation))->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('reservations', 0);
        $batch->update(['opens_at' => Registration::time()->subSecond()]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('options.0.state', 'open'));
        $this->post('/reservasi', $this->input($institution, $allocation))->assertSessionHasNoErrors()->assertRedirect('/daftar');
    }

    public function test_partial_status_reload_does_not_return_form_or_sensitive_hold_fields(): void
    {
        [$institution, $batch, $allocation] = $this->fixture();
        $this->post('/reservasi', $this->input($institution, $allocation))->assertSessionHasNoErrors();
        $id = Reservation::sole()->id;
        $batch->update(['status' => 'closed']);
        $this->get('/daftar')->assertInertia(fn (Assert $page) => $page
            ->where('reservation.id', $id)->where('options.0.state', 'closed'));
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/daftar')), 'X-Inertia-Partial-Component' => 'Register', 'X-Inertia-Partial-Data' => 'options,server_time'])
            ->get('/daftar')->assertOk()->assertJsonPath('props.options.0.state', 'closed')
            ->assertJsonStructure(['props' => ['options', 'server_time']])->assertJsonMissingPath('props.reservation')
            ->assertJsonMissingPath('props.institutions')->assertJsonMissingPath('props.consent');
        $this->post('/reservasi/'.$id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tickets', 0);
        $this->approveSubmitted($id);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_draft_invitation_and_inactive_participant_types_do_not_supply_public_countdown(): void
    {
        [, $batch, $allocation] = $this->fixture();
        $batch->update(['status' => 'draft']);
        $invitationBatch = Batch::create(['name' => 'Undangan Uji', 'status' => 'scheduled', 'opens_at' => Registration::time()->addHour(), 'closes_at' => Registration::time()->addHours(2)]);
        Allocation::create(['batch_id' => $invitationBatch->id, 'activity_id' => 1, 'participant_type_id' => ParticipantType::where('code', 'internal')->value('id'), 'lane' => 'internal', 'quota' => 10]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('options', 0));
        $batch->update(['status' => 'scheduled', 'opens_at' => Registration::time()->addHour()]);
        ParticipantType::findOrFail($allocation->participant_type_id)->update(['active' => false]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('options', 0));
    }

    public function test_valid_and_pending_fill_quota_while_only_unsubmitted_holds_are_temporary(): void
    {
        [$institution, , $allocation] = $this->fixture(2);
        $service = app(Registration::class);
        $this->issue($service, $service->reserve($this->input($institution, $allocation), 'one')->id, 'one', $this->answers());
        $hold = $service->reserve($this->input($institution, $allocation, 2), 'two');
        $this->assertSame('held', $service->options()[0]['state']);
        $submission = $service->submit($hold->id, 'two', $this->answers());
        $option = $service->options()[0];
        $this->assertSame('sold_out', $option['state']);
        $this->assertSame(1, $option['issued']);
        $this->assertSame(1, $option['pending']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('options.0.state', 'sold_out'));
        $service->reject($submission->id, $this->reviewer(), 'Penolakan sintetis untuk menguji kuota');
        $hold = $service->reserve($this->input($institution, $allocation, 3), 'three');
        $this->assertSame('held', $service->options()[0]['state']);
        $hold->update(['expires_at' => Registration::time()->subSecond()]);
        $this->assertSame('open', $service->options()[0]['state']);
    }
}
