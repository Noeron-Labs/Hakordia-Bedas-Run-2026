<?php

namespace Tests\Feature;

use App\Models\EventSetting;
use App\Models\ParticipantType;
use App\Models\Ticket;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use DatabaseMigrations,EventFixture;

    public function test_reservation_resume_expiry_idempotent_ticket_and_encryption(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $input = $this->input($i, $a);
        $r = $s->reserve($input, 'owner');
        EventSetting::find(1)->update(['reservation_minutes' => 5]);
        $resume = $s->reserve($input, 'owner');
        $this->assertSame($r->id, $resume->id);
        $this->assertTrue($r->expires_at->equalTo($resume->expires_at));
        $this->assertSame(0, $i->fresh()->last_bib);
        $b->update(['status' => 'closed']);
        $ticket = $this->issue($s, $r->id, 'owner', $this->answers());
        $this->assertSame($ticket->id, $this->issue($s, $r->id, 'owner', $this->answers())->id);
        $this->assertSame('520001', $ticket->bib);
        $this->assertSame(1, Ticket::count());
        $this->assertNotSame($input['nik'], DB::table('identities')->value('nik'));
        $this->assertNotSame($input['whatsapp'], DB::table('reservations')->value('whatsapp'));
        $this->assertStringNotContainsString($input['whatsapp'], DB::table('tickets')->value('private_data'));
        $this->assertSame(64, strlen($ticket->qr_token));
        $this->assertNotSame($ticket->qr_token, $ticket->access_token);
        $this->assertSame(0, $s->counts($a)['available'] - 19);
        $this->get('/tiket/'.$ticket->access_token)->assertOk()->assertDontSee($input['nik'])->assertDontSee($input['whatsapp']);
        $this->get('/tiket/'.$ticket->qr_token)->assertNotFound();
        $this->get('/tiket/'.$ticket->access_token.'/qr')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get('/tiket/'.$ticket->access_token.'/unduh')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_expired_hold_cannot_confirm_and_releases_once(): void
    {
        [$i,$b,$a] = $this->fixture(1);
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        $r->update(['expires_at' => Registration::time()->subSecond()]);
        try {
            $this->issue($s, $r->id, 'owner', $this->answers());
            $this->fail('Expired hold accepted');
        } catch (ValidationException) {
        }
        $this->assertSame(1, $s->counts($a)['available']);
        $this->assertSame(1, $s->expire());
        $this->assertSame(0, $s->expire());
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, $i->fresh()->last_bib);
    }

    public function test_nik_in_other_session_cannot_resume_and_cancel_is_idempotent(): void
    {
        [$i,$b,$a] = $this->fixture(1);
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        try {
            $s->reserve($this->input($i, $a), 'other');
            $this->fail('Cross-session access');
        } catch (ValidationException) {
        }
        $s->cancel($r->id, 'owner');
        $s->cancel($r->id, 'owner');
        $this->assertSame(1, $s->counts($a)['available']);
    }

    public function test_bib_capacity_at_9999_and_cancelled_tickets_never_release_number_or_quota(): void
    {
        [$i,$b,$a] = $this->fixture(3);
        $this->occupyBibs('public');
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        try {
            $s->reserve($this->input($i, $a, 2), 'other');
            $this->fail('BIB capacity ignored');
        } catch (ValidationException) {
        }
        $t = $this->issue($s, $r->id, 'owner', $this->answers());
        $this->assertSame('529999', $t->bib);
        $t->update(['status' => 'cancelled']);
        $this->assertSame(9999, DB::table('bib_numbers')->where('lane', 'public')->count());
        $this->assertSame(2, $s->counts($a)['available']);
        $this->expectException(ValidationException::class);
        $s->reserve($this->input($i, $a, 3), 'third');
    }

    public function test_admin_cannot_reduce_quota_or_change_used_prefix(): void
    {
        [$i,$b,$a] = $this->fixture(2);
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/data/allocations/'.$a->id, [...$a->only('batch_id', 'activity_id', 'participant_type_id'), 'quota' => 0])->assertSessionHasErrors('registration');
        $this->actingAs($admin)->put('/admin/bib-prefix', ['public' => '54', 'internal' => '53', 'inclusive' => '7'])->assertSessionHasErrors('registration');
        $this->assertSame(2, $a->fresh()->quota);
        $this->assertSame('05', $i->fresh()->prefix);
    }

    public function test_internal_is_closed_and_redis_flush_does_not_change_inventory(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        $before = $s->counts($a);
        $this->assertSame('15', (string) config('database.redis.cache.database'));
        Redis::connection('cache')->flushdb();
        $this->assertSame($before, $s->counts($a));
        $a->update(['lane' => 'internal', 'participant_type_id' => ParticipantType::where('code', 'internal')->value('id')]);
        $this->assertSame([], $s->options());
        $this->expectException(ValidationException::class);
        $s->reserve($this->input($i, $a, 2), 'other');
    }

    public function test_schedule_held_and_sold_out_are_distinct_and_future_is_not_open(): void
    {
        [$i,$b,$a] = $this->fixture(1);
        $s = app(Registration::class);
        $b->update(['opens_at' => Registration::time()->addHour()]);
        $this->assertSame('scheduled', $s->options()[0]['state']);
        try {
            $s->reserve($this->input($i, $a), 'owner');
            $this->fail('Future schedule');
        } catch (ValidationException) {
        }
        $b->update(['opens_at' => Registration::time()->subHour()]);
        $r = $s->reserve($this->input($i, $a), 'owner');
        $this->assertSame('held', $s->options()[0]['state']);
        $this->issue($s, $r->id, 'owner', $this->answers());
        $this->assertSame('sold_out', $s->options()[0]['state']);
    }

    public function test_legacy_failure_after_counter_update_rolls_back_ticket_and_bib_together(): void
    {
        [$i, $b, $a] = $this->fixture();
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        $this->markLegacy($r, $i);
        Ticket::creating(function () {
            throw new \RuntimeException('Kegagalan sintetis saat simpan tiket.');
        });
        try {
            $this->issue($s, $r->id, 'owner', $this->answers());
            $this->fail('Kegagalan simpan tidak terjadi.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Kegagalan sintetis saat simpan tiket.', $e->getMessage());
        } finally {
            Ticket::flushEventListeners();
        }
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, $i->fresh()->last_bib);
        $this->assertSame('submitted', $r->fresh()->status);
        $this->assertDatabaseHas('submissions', ['reservation_id' => $r->id, 'status' => 'pending']);
        $this->assertSame('05001', $this->issue($s, $r->id, 'owner', $this->answers())->bib);
    }
}
