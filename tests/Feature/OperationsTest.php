<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\Booth;
use App\Models\BoothEntry;
use App\Models\Pickup;
use App\Models\User;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\Support\EventFixture;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use DatabaseMigrations,EventFixture;

    public function test_preview_collect_correct_and_booth_have_separate_effects(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $ops = app(Operations::class);
        $admin = $this->admin();
        $t = $this->issue($s, $s->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $this->assertNull($ops->preview($t)['pickup']);
        $this->assertSame(0, Pickup::count());
        $ops->collect($t->qr_token, $admin->id);
        $ops->collect($t->qr_token, $admin->id);
        $this->assertSame(1, Pickup::count());
        $this->assertSame(1, Audit::where('action', 'race_pack.collected')->count());
        $booth = Booth::create(['name' => 'Booth Uji', 'display_token' => str_repeat('a', 64), 'display_hash' => hash('sha256', str_repeat('a', 64))]);
        $key = (string) Str::uuid();
        $ops->enqueue($booth->id, $t->qr_token, $key);
        $ops->enqueue($booth->id, $t->qr_token, $key);
        $this->assertSame(1, BoothEntry::count());
        $this->assertNull($booth->fresh()->current_ticket_id);
        $ops->control($booth->id, 'next', null, $admin->id);
        $this->assertSame($t->id, $booth->fresh()->current_ticket_id);
        $ops->control($booth->id, 'reset', null, $admin->id);
        $ops->enqueue($booth->id, $t->qr_token, (string) Str::uuid());
        $this->assertSame(2, BoothEntry::count());
        $this->assertSame(1, Pickup::whereNull('revoked_at')->count());
        $this->get('/display/'.str_repeat('a', 64).'/state')->assertOk()->assertJson(['current' => null])->assertDontSee('private_data');
        $ops->correct($t->id, $admin->id, 'Koreksi pengujian sintetis');
        $this->assertSame(0, Pickup::whereNull('revoked_at')->count());
        $ops->collect($t->qr_token, $admin->id);
        $this->assertSame(1, Pickup::count());
    }

    public function test_roles_and_invalid_tokens_do_not_expose_participants(): void
    {
        $staff = User::factory()->create(['role' => 'race_pack']);
        $this->get('/admin/peserta-ekspor')->assertRedirect('/masuk');
        $this->postJson('/petugas/race-pack/scan', ['token' => str_repeat('a', 64)])->assertUnauthorized();
        $this->actingAs($staff)->get('/admin/peserta-ekspor')->assertForbidden();
        $this->actingAs($staff)->get('/petugas/booth')->assertForbidden();
        $this->actingAs($staff)->postJson('/petugas/race-pack/scan', ['token' => str_repeat('a', 64)])->assertNotFound();
        $staff->update(['active' => false]);
        $this->actingAs($staff->fresh())->get('/petugas/race-pack')->assertForbidden();
    }

    public function test_cancelled_ticket_is_rejected_by_both_operations(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $admin = $this->admin();
        $t = $this->issue($s, $s->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $t->update(['status' => 'cancelled']);
        $this->actingAs($admin)->postJson('/petugas/race-pack/scan', ['token' => $t->qr_token])->assertUnprocessable();
        $booth = Booth::create(['name' => 'Uji', 'display_token' => str_repeat('b', 64), 'display_hash' => hash('sha256', str_repeat('b', 64))]);
        $this->postJson('/petugas/booth/'.$booth->id.'/antrean', ['token' => $t->qr_token, 'request_key' => (string) Str::uuid()])->assertUnprocessable();
    }

    public function test_booth_queue_uses_scan_order_even_with_identical_timestamps(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $ops = app(Operations::class);
        $user = $this->admin();
        $first = $this->issue($s, $s->reserve($this->input($i, $a, 1), 'one')->id, 'one', $this->answers());
        $second = $this->issue($s, $s->reserve($this->input($i, $a, 2), 'two')->id, 'two', $this->answers());
        $booth = Booth::create(['name' => 'Booth FIFO', 'display_token' => str_repeat('d', 64), 'display_hash' => hash('sha256', str_repeat('d', 64))]);
        $ops->enqueue($booth->id, $first->qr_token, (string) Str::uuid());
        $ops->enqueue($booth->id, $second->qr_token, (string) Str::uuid());
        BoothEntry::query()->update(['created_at' => now()->startOfSecond()]);
        $this->actingAs($user)->getJson('/petugas/booth/'.$booth->id.'/state')->assertOk()->assertJsonPath('entries.0.bib', $first->displayBib())->assertJsonPath('entries.1.bib', $second->displayBib());
        $ops->control($booth->id, 'next', null, $user->id);
        $this->assertSame($first->id, $booth->fresh()->current_ticket_id);
        $ops->control($booth->id, 'next', null, $user->id);
        $this->assertSame($second->id, $booth->fresh()->current_ticket_id);
    }

    public function test_booth_scan_displays_immediately_and_late_retries_never_replace_the_next_participant(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $first = $this->issue($service, $service->reserve($this->input($institution, $allocation, 1), 'first')->id, 'first', $this->answers());
        $second = $this->issue($service, $service->reserve($this->input($institution, $allocation, 2), 'second')->id, 'second', $this->answers());
        $booth = Booth::create(['name' => 'Scan langsung', 'display_token' => str_repeat('f', 64), 'display_hash' => hash('sha256', str_repeat('f', 64))]);
        $operator = User::factory()->create(['role' => 'booth']);
        $url = '/petugas/booth/'.$booth->id.'/antrean';
        $key = (string) Str::uuid();
        $this->actingAs($operator)->postJson($url, ['token' => $first->qr_token, 'request_key' => $key])
            ->assertOk()->assertJsonPath('current.id', $first->id)->assertJsonPath('entries.0.status', 'showing');
        $this->getJson('/display/'.$booth->display_token.'/state')->assertOk()->assertExactJson(['current' => app(Operations::class)->poster($first)]);
        $duplicate = (string) Str::uuid();
        $this->postJson($url, ['token' => $first->qr_token, 'request_key' => $duplicate])->assertOk();
        $this->assertDatabaseCount('booth_entries', 1);
        $this->assertSame(1, Audit::where('action', 'booth.show')->count());
        $this->postJson($url, ['token' => $second->qr_token, 'request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('current.id', $second->id);
        $this->postJson($url, ['token' => $first->qr_token, 'request_key' => $key])->assertOk()->assertJsonPath('current.id', $second->id);
        $this->postJson($url, ['token' => $first->qr_token, 'request_key' => $duplicate])->assertOk()->assertJsonPath('current.id', $second->id);
        $this->postJson($url, ['token' => $second->qr_token, 'request_key' => $key])->assertUnprocessable();
        $this->assertDatabaseCount('booth_entries', 2);
        $this->assertDatabaseHas('booth_entries', ['ticket_id' => $first->id, 'status' => 'done']);
        $this->assertSame(1, BoothEntry::where('status', 'showing')->count());
        $this->assertDatabaseCount('pickups', 0);
        $this->postJson($url, ['token' => $first->qr_token, 'request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('current.id', $first->id);
        $this->assertDatabaseCount('booth_entries', 3);
        $this->postJson('/petugas/booth/'.$booth->id.'/kontrol', ['command' => 'reset'])->assertOk()->assertJsonPath('current', null);
        $operator->update(['active' => false]);
        $this->actingAs($operator->fresh())->postJson($url, ['token' => $first->qr_token, 'request_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_failed_display_rolls_back_scan_entry_and_leaves_current_poster_intact(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($institution, $allocation), 'rollback')->id, 'rollback', $this->answers());
        $operator = $this->admin();
        $booth = Booth::create(['name' => 'Rollback scan', 'display_token' => str_repeat('d', 64), 'display_hash' => hash('sha256', str_repeat('d', 64))]);
        $ops = new class extends Operations
        {
            public function control(int $id, string $command, ?string $entry, int $user): void
            {
                parent::control($id, $command, $entry, $user);
                throw new \RuntimeException('Gagal sintetis setelah update display');
            }
        };
        try {
            $ops->scanBooth($booth->id, $ticket->qr_token, (string) Str::uuid(), $operator->id);
            $this->fail('Seharusnya gagal');
        } catch (\RuntimeException $error) {
            $this->assertSame('Gagal sintetis setelah update display', $error->getMessage());
        }
        $this->assertNull($booth->fresh()->current_ticket_id);
        $this->assertDatabaseCount('booth_entries', 0);
        $this->assertSame(0, Audit::where('action', 'booth.show')->count());
        $this->assertSame(0, Audit::where('action', 'booth.scanned')->count());
    }

    public function test_display_identifies_all_categories_without_exposing_medical_or_contact_data(): void
    {
        [$institution, $batch, $initial] = $this->fixture();
        [, , $grant, $invited] = $this->invitationFixture($batch, $institution);
        $service = app(Registration::class);
        $booth = Booth::create(['name' => 'Display Uji', 'display_token' => str_repeat('e', 64), 'display_hash' => hash('sha256', str_repeat('e', 64))]);
        foreach ([1 => 'BEDAS RUN 5K', 2 => 'INCLUSIVE RUN 2K', 3 => 'INTEGRITY PARADE'] as $activity => $name) {
            $allocation = $activity === 1 ? $initial : $invited[$activity - 1];
            $hold = $service->reserve($this->input($institution, $allocation, $activity), 'display'.$activity, $activity === 1 ? null : $grant);
            $ticket = $this->issue($service, $hold->id, 'display'.$activity, [...$this->answers(), 'medical_history' => 'Kondisi sintetis terbatas']);
            $booth->update(['current_ticket_id' => $ticket->id]);
            $this->getJson('/display/'.$booth->display_token.'/state')->assertOk()->assertExactJson(['current' => [
                'id' => $ticket->id, 'name' => $ticket->name, 'bib' => $ticket->displayBib(), 'activity_id' => $activity, 'activity' => $name,
            ]]);
        }
        $booth->update(['current_ticket_id' => null]);
        $this->getJson('/display/'.$booth->display_token.'/state')->assertOk()->assertExactJson(['current' => null]);
        $this->getJson('/display/'.str_repeat('f', 64).'/state')->assertNotFound();
    }
}
