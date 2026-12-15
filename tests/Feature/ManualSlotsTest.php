<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Submission;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ManualSlotsTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_manual_slots_reduce_public_options_and_admission_without_creating_participants(): void
    {
        [, , $a] = $this->fixture(250);
        $a->update(['manual_slots' => 14]);
        $service = app(Registration::class);
        $this->assertSame(250, $a->fresh()->quota);
        $this->assertSame(236, $service->counts($a)['available']);
        $this->assertSame(236, $service->options()[0]['available']);
        $this->assertSame(236, $service->admissionSnapshot()['remaining']);
        $this->assertSame(0, Reservation::count());
        $this->assertSame(0, Submission::count());
        $this->actingAs($this->admin())->get('/panel')->assertInertia(fn (Assert $page) => $page
            ->where('allocations.0.quota', 250)->where('allocations.0.manual_slots', 14)
            ->where('allocations.0.available', 236)->where('summary.pending', 0));
    }

    public function test_public_claims_cannot_use_manual_slots_and_pending_exhaustion_is_sold_out(): void
    {
        [$i, , $a] = $this->fixture(3);
        $a->update(['manual_slots' => 2]);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $this->assertSame($hold->id, $service->reserve($this->input($i, $a), 'owner')->id);
        $this->assertSame('held', $service->options()[0]['state']);
        try {
            $service->reserve($this->input($i, $a, 2), 'other');
            $this->fail('Slot pengisian manual tidak boleh diklaim publik.');
        } catch (ValidationException) {
            $this->assertSame(1, Reservation::count());
        }
        $service->submit($hold->id, 'owner', $this->answers());
        $this->assertSame('sold_out', $service->options()[0]['state']);
        $this->assertSame(0, $service->admissionSnapshot()['remaining']);
        $this->assertSame(2, $a->fresh()->manual_slots);
        $this->assertSame(3, $a->fresh()->quota);
    }

    public function test_releasing_manual_capacity_and_submitting_later_is_atomic_and_remains_visible(): void
    {
        [$i, , $a] = $this->fixture(1);
        $a->update(['manual_slots' => 1]);
        $service = app(Registration::class);
        try {
            $service->locked(function () use ($a, $service, $i) {
                $a->decrement('manual_slots');
                $service->reserve($this->input($i, $a), 'manual');
                throw new \RuntimeException('Rollback sintetis');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Rollback sintetis', $e->getMessage());
        }
        $this->assertSame(1, $a->fresh()->manual_slots);
        $this->assertSame(0, Reservation::count());
        $submission = $service->locked(function () use ($a, $service, $i) {
            $a->refresh()->decrement('manual_slots');
            $hold = $service->reserve($this->input($i, $a), 'manual');

            return $service->submit($hold->id, 'manual', $this->answers());
        });
        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertSame(1, Submission::count());
        $this->assertSame(0, $a->fresh()->manual_slots);
        $this->assertSame(0, $service->counts($a->fresh())['available']);
        $this->assertSame('sold_out', $service->options()[0]['state']);
    }

    public function test_admin_cannot_reduce_quota_below_manual_and_occupied_slots_or_overwrite_manual_slots(): void
    {
        [$i, , $a] = $this->fixture(3);
        $a->update(['manual_slots' => 2]);
        app(Registration::class)->reserve($this->input($i, $a), 'owner');
        $payload = $a->only('batch_id', 'activity_id', 'participant_type_id', 'quota');
        $this->actingAs($this->admin())->put('/admin/data/allocations/'.$a->id, [...$payload, 'quota' => 2])
            ->assertSessionHasErrors('registration');
        $this->put('/admin/data/allocations/'.$a->id, [...$payload, 'manual_slots' => 0])->assertSessionHasNoErrors();
        $this->assertSame(2, $a->fresh()->manual_slots);
        $this->assertSame(3, $a->fresh()->quota);
    }

    public function test_admin_cannot_delete_or_move_an_allocation_with_manual_slots(): void
    {
        [, $batch, $a] = $this->fixture(3);
        $a->update(['manual_slots' => 2]);
        $this->actingAs($this->admin())->delete('/admin/data/allocations/'.$a->id)
            ->assertSessionHasErrors('registration');
        $this->put('/admin/data/allocations/'.$a->id, [
            ...$a->only('batch_id', 'activity_id', 'participant_type_id', 'quota'), 'activity_id' => 2,
        ])->assertSessionHasErrors('registration');
        $this->assertSame(2, $a->fresh()->manual_slots);
        $this->assertSame(1, $a->fresh()->activity_id);
    }
}
