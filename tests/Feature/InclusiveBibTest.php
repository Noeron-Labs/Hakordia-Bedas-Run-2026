<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Ticket;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class InclusiveBibTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_installation_defaults_are_5_9_and_one_shared_7_series(): void
    {
        $this->assertSame(['inclusive' => '7', 'internal' => '9', 'public' => '5'], DB::table('bib_series')->orderBy('lane')->pluck('prefix', 'lane')->all());
        $this->actingAs($this->admin())->get('/admin/instansi')->assertInertia(fn (Assert $p) => $p->has('bib_series', 3));
    }

    public function test_new_disability_and_companions_share_a_sequence_while_main_without_disability_stays_internal(): void
    {
        [$i, $batch, $public] = $this->fixture();
        DB::table('bib_series')->where('lane', 'public')->update(['prefix' => '5']);
        DB::table('bib_series')->where('lane', 'internal')->update(['prefix' => '9']);
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 12);
        $service = app(Registration::class);
        $expected = [[true, false, '70001', null], [false, true, '90001', '70002'], [true, true, '70003', '70004'], [false, false, '90002', null]];
        foreach ($expected as $n => [$disabled, $pair, $mainBib, $childBib]) {
            $input = [...$this->input($i, $allocations[1], $n + 1), ...$this->answers(), 'is_disabled' => $disabled, 'has_companion' => $pair,
                'companion' => [...$this->answers(), 'name' => 'Pendamping Sintetis', 'nik' => str_pad((string) ($n + 100), 16, '0', STR_PAD_LEFT), 'whatsapp' => '081234567890', 'gender' => 'Perempuan']];
            $root = $service->submitInvitation($input, 'case'.$n, $grant);
            $this->assertSame($root->id, $service->submitInvitation($input, 'case'.$n, $grant)->id);
            $this->assertSame($mainBib, DB::table('bib_numbers')->where('reservation_id', $root->reservation_id)->value('bib'));
            $child = Reservation::where('parent_reservation_id', $root->reservation_id)->first();
            if ($pair) {
                $this->assertSame('inclusive', $child->bib_lane);
                $this->assertSame($childBib, DB::table('bib_numbers')->where('reservation_id', $child->id)->value('bib'));
            } else {
                $this->assertNull($child);
            }
            $ticket = $service->approve($root->id, $this->reviewer());
            $this->assertSame('M2 '.$mainBib, $ticket->displayBib());
            $this->assertSame($ticket->id, $service->approve($root->id, $this->reviewer())->id);
        }
        $publicHold = $service->reserve([...$this->input($i, $public, 9), 'is_disabled' => true, 'bib_lane' => 'inclusive'], 'public');
        $this->assertSame('public', $publicHold->bib_lane);
        $this->assertSame('50001', DB::table('bib_numbers')->where('reservation_id', $publicHold->id)->value('bib'));
        $this->assertSame(6, Ticket::count());
        $this->assertSame(4, Ticket::where('bib_lane', 'inclusive')->count());
    }

    public function test_special_number_is_protected_in_both_possible_series_then_follows_disability_without_changing_ordinal(): void
    {
        [$i, $batch] = $this->fixture();
        DB::table('bib_series')->where('lane', 'internal')->update(['prefix' => '9']);
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 10);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Undangan Khusus Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $this->assertDatabaseHas('bib_numbers', ['bib' => '90001', 'invitation_id' => $draft->id, 'reservation_id' => null]);
        $service = app(Registration::class);
        $automatic = $service->submitInvitation([...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true], 'auto', $grant);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70002', 'reservation_id' => $automatic->reservation_id]);
        $special = $service->submitInvitation([...$this->input($i, $allocations[1], 2), ...$this->answers(), 'is_disabled' => true], 'special', ['id' => $draft->id, 'token_hash' => $draft->token_hash]);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'lane' => 'inclusive', 'number' => 1, 'invitation_id' => $draft->id, 'reservation_id' => $special->reservation_id]);
        $this->assertDatabaseMissing('bib_numbers', ['bib' => '90001']);
        $service->reject($special->id, $this->reviewer(), 'Penolakan sintetis');
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'invitation_id' => $draft->id, 'reservation_id' => null]);
        $this->post('/admin/undangan-peserta/'.$draft->id.'/batalkan')->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('bib_numbers', ['bib' => '70001']);
    }

    public function test_special_booking_cannot_take_an_ordinal_already_used_in_shared_series(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        app(Registration::class)->submitInvitation([...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true], 'auto', $grant);
        $before = Invitation::count();
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Nomor Bentrok Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasErrors('registration');
        $this->assertSame($before, Invitation::count());
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'invitation_id' => null]);
    }

    public function test_last_shared_number_cannot_leave_half_of_a_pair_or_consume_an_ordinary_number(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $this->occupyBibs('inclusive');
        try {
            app(Registration::class)->submitInvitation([...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true, 'has_companion' => true,
                'companion' => [...$this->answers(), 'nik' => '0000000000000002', 'whatsapp' => '081234567890']], 'pair', $grant);
            $this->fail('Satu nomor tidak cukup untuk dua peserta.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('identities', 0);
            $this->assertDatabaseCount('reservations', 0);
            $this->assertDatabaseCount('submissions', 0);
            $this->assertDatabaseCount('bib_numbers', 9998);
            $this->assertSame(0, DB::table('bib_numbers')->where('lane', 'internal')->count());
        }
    }

    public function test_full_ordinary_series_does_not_hide_invitation_slots_available_in_shared_series(): void
    {
        [$i, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $this->occupyBibs('internal', 9999);
        $service = app(Registration::class);
        $this->assertSame('open', $service->options($invitation)[0]['state']);
        $submission = $service->submitInvitation([...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true], 'disabled', $grant);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'reservation_id' => $submission->reservation_id]);
    }

    public function test_three_prefixes_are_editable_distinct_support_swaps_and_lock_after_shared_usage(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $this->actingAs($this->admin());
        $this->put('/admin/bib-prefix', ['public' => '5', 'internal' => '9', 'inclusive' => '9'])->assertSessionHasErrors('inclusive');
        $this->put('/admin/bib-prefix', ['public' => '7', 'internal' => '52', 'inclusive' => '53'])->assertSessionHasNoErrors();
        $this->assertSame(['inclusive' => '53', 'internal' => '52', 'public' => '7'], DB::table('bib_series')->orderBy('lane')->pluck('prefix', 'lane')->all());
        $this->put('/admin/bib-prefix', ['public' => '5', 'internal' => '9', 'inclusive' => '007'])->assertSessionHasNoErrors();
        app(Registration::class)->submitInvitation([...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true], 'shared', $grant);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '0070001']);
        $this->put('/admin/bib-prefix', ['public' => '5', 'internal' => '9', 'inclusive' => '8'])->assertSessionHasErrors('registration');
        $this->assertDatabaseHas('bib_series', ['lane' => 'inclusive', 'prefix' => '007']);
    }

    public function test_upgrade_preserves_used_prefixes_bookings_legacy_holds_and_ticket_snapshots(): void
    {
        [$i, $batch, $public] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $public), 'public');
        $ticket = $this->issue($service, $service->reserve($this->input($i, $allocations[1], 2), 'old', $grant)->id, 'old', [...$this->answers(), 'is_disabled' => true]);
        $before = DB::table('tickets')->where('id', $ticket->id)->first();
        $migration = require database_path('migrations/2026_11_06_000018_add_inclusive_bib_series.php');
        $migration->up();
        $this->assertDatabaseHas('bib_series', ['lane' => 'public', 'prefix' => '52']);
        $this->assertDatabaseHas('bib_series', ['lane' => 'internal', 'prefix' => '53']);
        $this->assertSame((array) $before, (array) DB::table('tickets')->where('id', $ticket->id)->first());
        $this->assertSame('internal', $ticket->bib_lane);
        $this->assertTrue($hold->expires_at->equalTo($hold->fresh()->expires_at));
        $this->assertSame('M2 530001', $ticket->fresh()->displayBib());
        $this->assertSame($invitation->id, Reservation::findOrFail($ticket->reservation_id)->invitation_id);
    }
}
