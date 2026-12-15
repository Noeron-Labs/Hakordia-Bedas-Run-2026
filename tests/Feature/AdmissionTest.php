<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Reservation;
use App\Models\Submission;
use App\Services\Admission;
use App\Services\Registration;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Predis\Client;
use Predis\Response\ServerException;
use Symfony\Component\Process\Process;
use Tests\Support\EventFixture;
use Tests\TestCase;

class AdmissionTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    private Admission $gate;

    private Client $redis;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'admission.enabled' => true,
            'admission.limit' => 1,
            'admission.rate' => 1,
            'admission.prefix' => 'hakordia:test:admission:' . Str::random(16) . ':',
            'admission.secure_cookie' => false
        ]);
        $this->redis = new Client([
            'host' => config('admission.host'),
            'port' => config('admission.port'),
            'password' => config('admission.password') ?: null,
            'database' => config('admission.database')
        ]);
        $this->gate = new Admission(config('admission'), config('app.key'), $this->redis);
        $this->gate->publishAvailability([['state' => 'open', 'available' => 10000]]);
        $this->app->instance(Admission::class, $this->gate);
    }

    protected function tearDown(): void
    {
        if (isset($this->gate)) {
            $this->redis->del(...$this->gate->keys());
        }
        parent::tearDown();
    }

    private function id(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function test_fifo_capacity_release_expiry_and_multiple_tabs_are_atomic(): void
    {
        $this->assertTrue($this->gate->prepare([]));
        $first = $this->id();
        $second = $this->id();
        $third = $this->id();
        $this->assertSame('admitted', $this->gate->poll($first)['state']);
        $this->assertSame(1, $this->gate->poll($second)['position']);
        $this->assertSame(2, $this->gate->poll($third)['position']);
        $this->assertSame(1, $this->gate->poll($second)['position']);
        $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[0]));
        $this->gate->protect($first, time() + 120, 'hold-first');
        $this->assertFalse($this->gate->release($first, 'old-tab-hold'));
        $this->assertTrue($this->gate->allowed($this->gate->sign($first)));
        $this->assertTrue($this->gate->release($first, 'hold-first'));
        $this->redis->del($this->gate->keys()[4]);
        $this->assertSame('waiting', $this->gate->poll($third)['state']);
        $this->assertTrue($this->gate->allowed($this->gate->sign($second)));
        $this->assertFalse($this->gate->allowed($this->gate->sign($third)));
        $this->redis->zadd($this->gate->keys()[0], [$second => 1]);
        $this->redis->del($this->gate->keys()[4]);
        $this->assertSame('admitted', $this->gate->poll($third)['state']);
    }

    public function test_redis_state_loss_pauses_admission_and_prepare_preserves_owned_holds(): void
    {
        $this->assertSame('paused', $this->gate->poll($this->id())['state']);
        $this->assertTrue($this->gate->prepare(['existing-hold' => time() + 180]));
        $this->assertFalse($this->gate->prepare([]));
        $this->assertSame('waiting', $this->gate->poll($this->id())['state']);
        $this->redis->del(...$this->gate->keys());
        $this->assertSame('paused', $this->gate->poll($this->id())['state']);
    }

    public function test_tokens_cannot_be_forged_and_legacy_cookie_is_authenticated(): void
    {
        $id = $this->id();
        $cookie = $this->gate->sign($id);
        $this->assertSame($id, $this->gate->visitor($cookie));
        $this->assertNull($this->gate->visitor($id . '.' . str_repeat('0', 64)));
        $this->assertFalse($this->gate->hasHoldPass($cookie));
        $this->assertTrue($this->gate->hasHoldPass($this->gate->holdPass($id, time() + 100)));
        $this->assertFalse($this->gate->hasHoldPass($this->gate->holdPass($id, time() - 1)));
        $key = base64_decode(substr(config('app.key'), 7));
        $legacy = (new Encrypter($key, 'AES-256-CBC'))->encrypt(CookieValuePrefix::create('hakordia_active_form', $key) . '1', false);
        $this->assertTrue($this->gate->legacyHoldCookie($legacy));
        $this->assertFalse($this->gate->legacyHoldCookie('1'));
    }

    public function test_direct_get_post_and_forged_cookie_cannot_bypass_gate_but_invitation_is_unaffected(): void
    {
        $this->fixture();
        $this->get('/daftar')->assertRedirect('/waiting-room.html');
        $this->post('/reservasi', [])->assertRedirect('/waiting-room.html');
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(InertiaMiddleware::class)->version(Request::create('/daftar'))])->get('/daftar')->assertStatus(409)->assertHeader('X-Inertia-Location', '/waiting-room.html');
        $this->withCookie(Admission::VISITOR, $this->id() . '.' . str_repeat('0', 64))->get('/daftar')->assertStatus(409);
        $this->flushHeaders();
        $this->get('/daftar-undangan')->assertOk();
    }

    public function test_admitted_browser_can_reserve_refresh_and_submit_when_queue_is_unavailable(): void
    {
        [$institution,, $allocation] = $this->fixture();
        $this->gate->prepare([]);
        $id = $this->id();
        $this->assertSame('admitted', $this->gate->poll($id)['state']);
        $this->withUnencryptedCookie(Admission::VISITOR, $this->gate->sign($id));
        $this->get('/daftar')->assertOk();
        $this->post('/reservasi', $this->input($institution, $allocation))->assertRedirect('/daftar')->assertCookie(Admission::HOLD);
        $hold = Reservation::firstOrFail();
        $this->assertGreaterThanOrEqual($hold->expires_at->getTimestamp() * 1000, (int) $this->redis->zscore($this->gate->keys()[0], $id));
        $this->redis->del(...$this->gate->keys());
        $this->get('/daftar')->assertOk();
        $this->post('/reservasi/' . $hold->id . '/konfirmasi', $this->answers())->assertRedirect();
        $this->assertSame(1, Submission::count());
    }

    public function test_active_legacy_hold_survives_rollout_without_queue_cookie(): void
    {
        [$institution,, $allocation] = $this->fixture();
        $hold = app(Registration::class)->reserve($this->input($institution, $allocation), 'legacy-owner');
        $this->withSession(['registration_owner' => 'legacy-owner', 'reservation_id' => $hold->id]);
        $this->get('/daftar')->assertOk();
        $this->post('/reservasi/' . $hold->id . '/konfirmasi', $this->answers())->assertRedirect();
        $this->assertSame(1, Submission::count());
    }

    public function test_departed_waiter_expires_without_blocking_next_visitor(): void
    {
        $this->gate->prepare(['held' => time() + 180]);
        $first = $this->id();
        $second = $this->id();
        $this->gate->poll($first);
        $this->gate->poll($second);
        $this->redis->zadd($this->gate->keys()[2], [$first => 1]);
        $this->redis->zrem($this->gate->keys()[0], 'hold:held');
        $this->assertSame('admitted', $this->gate->poll($second)['state']);
    }

    public function test_refresh_restores_original_order_after_heartbeat_expiry_and_other_visitors_poll(): void
    {
        $this->gate->prepare(['held' => time() + 180]);
        $first = $this->id();
        $second = $this->id();
        $this->assertSame(1, $this->gate->poll($first)['position']);
        $this->assertSame(2, $this->gate->poll($second)['position']);
        $order = $this->redis->hget($this->gate->keys()[7], $first);
        $this->redis->zadd($this->gate->keys()[2], [$first => 1]);
        $this->assertSame(1, $this->gate->poll($second)['position']);
        $this->assertNull($this->redis->zscore($this->gate->keys()[1], $first));
        $this->assertSame(2, $this->gate->poll($this->id())['position']);
        $refreshed = new Admission(config('admission'), config('app.key'), $this->redis);
        $cookie = $this->gate->sign($first);
        for ($tab = 0; $tab < 3; $tab++) {
            $this->assertSame(1, $refreshed->poll($refreshed->visitor($cookie))['position']);
        }
        $this->assertSame($order, $this->redis->hget($this->gate->keys()[7], $first));
        $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[0]));
        $this->assertEquals(3, $this->redis->zcard($this->gate->keys()[1]));
    }

    public function test_inactive_visitors_keep_order_temporarily_without_blocking_live_visitors(): void
    {
        $this->gate->prepare(['held' => time() + 180]);
        $first = $this->id();
        $second = $this->id();
        $this->gate->poll($first);
        $this->gate->poll($second);
        $this->redis->zadd($this->gate->keys()[2], [$first => 1]);
        $this->redis->zrem($this->gate->keys()[0], 'hold:held');
        $this->assertSame('admitted', $this->gate->poll($second)['state']);
        $this->assertSame(1, $this->gate->poll($first)['position']);
        $this->assertNull($this->redis->hget($this->gate->keys()[7], $second));
    }

    public function test_retention_expiry_rejoins_at_back_and_remembered_positions_are_bounded(): void
    {
        config(['admission.max_waiting' => 2]);
        $gate = new Admission(config('admission'), config('app.key'), $this->redis);
        $gate->prepare(['held' => time() + 180]);
        $first = $this->id();
        $second = $this->id();
        $gate->poll($first);
        $gate->poll($second);
        $this->assertSame('full', $gate->poll($this->id())['state']);
        $this->redis->zadd($gate->keys()[2], [$first => 1]);
        $gate->poll($second);
        $this->assertSame('full', $gate->poll($this->id())['state']);
        $this->redis->zadd($gate->keys()[8], [$first => 1]);
        $this->assertSame(2, $gate->poll($first)['position']);
        $this->assertEquals(2, $this->redis->hlen($gate->keys()[7]));
    }

    public function test_rollout_keeps_waiters_and_existing_active_permission_without_reset(): void
    {
        $this->gate->prepare(['held' => time() + 180]);
        $first = $this->id();
        $second = $this->id();
        $this->redis->zadd($this->gate->keys()[1], [$first => 50, $second => 4000]);
        $this->redis->zadd($this->gate->keys()[2], [$first => (time() + 90) * 1000, $second => (time() + 90) * 1000]);
        $this->redis->set($this->gate->keys()[3], 4000);
        $legacy = $this->redis->eval(
            file_get_contents(base_path('docker/admission/queue.lua')),
            7,
            ...[...array_slice($this->gate->keys(), 0, 7), 'poll', $first, 1, 1, 120000, 90000, 20000]
        );
        $this->assertSame(['waiting', 0, 1], $legacy);
        $this->assertSame(1, $this->gate->poll($first)['position']);
        $this->assertSame(2, $this->gate->poll($second)['position']);
        $this->assertSame('50', $this->redis->hget($this->gate->keys()[7], $first));
        $this->assertSame('4000', $this->redis->hget($this->gate->keys()[7], $second));
        $this->assertSame(3, $this->gate->poll($this->id())['position']);
        $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[0]));
    }

    public function test_no_slots_stops_new_admission_but_preserves_owned_holds_and_waiting_order(): void
    {
        $this->gate->prepare([]);
        $first = $this->id();
        $waiter = $this->id();
        $this->assertSame('admitted', $this->gate->poll($first)['state']);
        $this->assertSame(1, $this->gate->poll($waiter)['position']);
        $this->gate->protect($first, time() + 180, 'owned-hold');
        foreach (['held', 'sold_out', 'scheduled', 'closed', 'unavailable'] as $state) {
            $this->gate->publishAvailability($state === 'closed' ? [] : [['state' => $state]]);
            $this->assertSame($state === 'held' ? 'full' : $state, $this->gate->poll($waiter)['state']);
            $this->assertSame($state === 'held' ? 'full' : $state, $this->gate->poll($this->id())['state']);
            $this->assertTrue($this->gate->allowed($this->gate->sign($first)));
            $this->assertFalse($this->gate->allowed($this->gate->sign($waiter)));
            $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[1]));
        }
        $this->redis->del($this->gate->keys()[9]);
        $this->assertSame('paused', $this->gate->poll($waiter)['state']);
        $this->assertSame('admitted', $this->gate->poll($first)['state']);
        $this->assertTrue($this->gate->release($first, 'owned-hold'));
        $this->gate->publishAvailability([['state' => 'sold_out'], ['state' => 'open', 'available' => 10000]]);
        $this->redis->del($this->gate->keys()[4]);
        $this->assertSame('admitted', $this->gate->poll($waiter)['state']);
    }

    public function test_stale_snapshot_blocks_unused_entry_permission_without_database_queries(): void
    {
        $this->gate->prepare([]);
        $id = $this->id();
        $this->gate->poll($id);
        $this->assertSame('held', $this->gate->publishAvailability([['state' => 'held']]));
        $this->assertFalse($this->gate->allowed($this->gate->sign($id)));
        $this->redis->del($this->gate->keys()[9]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->assertSame('paused', $this->gate->poll($id)['state']);
            $this->assertFalse($this->gate->allowed($this->gate->sign($id)));
            $this->assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_last_slot_owner_can_refresh_and_submit_after_waiters_are_sent_home(): void
    {
        [$institution,, $allocation] = $this->fixture(1);
        $this->gate->prepare([]);
        $id = $this->id();
        $this->gate->poll($id);
        $this->withUnencryptedCookie(Admission::VISITOR, $this->gate->sign($id));
        $this->get('/daftar')->assertOk();
        $this->post('/reservasi', $this->input($institution, $allocation))->assertRedirect('/daftar');
        $hold = Reservation::sole();
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('full', $this->gate->poll($this->id())['state']);
        $this->assertTrue($this->gate->allowed($this->gate->sign($id)));
        $this->get('/daftar')->assertOk();
        $this->post('/reservasi/' . $hold->id . '/konfirmasi', $this->answers())->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('sold_out', $this->gate->poll($this->id())['state']);
        $this->assertSame(1, Submission::count());
    }

    public function test_scheduler_snapshot_follows_holds_pending_approval_rejection_and_cancellation(): void
    {
        [$institution,, $allocation] = $this->fixture(1);
        $service = app(Registration::class);
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('open', $this->redis->get($this->gate->keys()[9]));
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('held', $this->redis->get($this->gate->keys()[9]));
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('sold_out', $this->redis->get($this->gate->keys()[9]));
        $service->reject($submission->id, $this->reviewer(), 'Alasan sintetis untuk menguji kuota');
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('open', $this->redis->get($this->gate->keys()[9]));
        $ticket = $this->issue($service, $service->reserve($this->input($institution, $allocation, 2), 'two')->id, 'two', $this->answers());
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('sold_out', $this->redis->get($this->gate->keys()[9]));
        $service->cancelTicket($ticket->id, $this->reviewer(), 'Pembatalan sintetis untuk menguji kuota');
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('open', $this->redis->get($this->gate->keys()[9]));
        $this->assertGreaterThan(0, $this->redis->ttl($this->gate->keys()[9]));
        $this->assertLessThanOrEqual(15, $this->redis->ttl($this->gate->keys()[9]));
    }

    public function test_queue_is_limited_by_remaining_slots_and_refresh_keeps_the_outside_deadline(): void
    {
        $this->gate->publishAvailability([['state' => 'open', 'available' => 3]]);
        $this->gate->prepare([]);
        $first = $this->id();
        $this->assertSame('admitted', $this->gate->poll($first)['state']);
        $this->assertSame(1, $this->gate->poll($this->id())['position']);
        $this->assertSame(2, $this->gate->poll($this->id())['position']);
        $outside = $this->id();
        $result = $this->gate->poll($outside);
        $this->assertSame('full', $result['state']);
        $this->assertGreaterThanOrEqual(45, $result['retry_after']);
        $this->assertLessThanOrEqual(60, $result['retry_after']);
        for ($refresh = 0; $refresh < 5; $refresh++) {
            $retry = $this->gate->poll($outside, true);
            $this->assertSame('full', $retry['state']);
            $this->assertSame($result['expires_at'], $retry['expires_at']);
        }
        $this->assertNull($this->redis->hget($this->gate->keys()[7], $outside));
        $this->assertSame('idle', $this->gate->poll($this->id(), true)['state']);
        $this->gate->publishAvailability([['state' => 'open', 'available' => 4]]);
        $this->assertSame('full', $this->gate->poll($outside, true)['state']);
        $this->redis->zadd($this->gate->keys()[11], [$outside => $this->gate->clock() - 1]);
        $this->assertSame(3, $this->gate->poll($outside, true)['position']);
        $this->assertEquals(4, $this->redis->zcard($this->gate->keys()[0]) + $this->redis->zcard($this->gate->keys()[1]));
    }

    public function test_postgres_holds_and_their_bound_form_permits_are_counted_once(): void
    {
        $this->gate->prepare([]);
        $first = $this->id();
        $this->gate->poll($first);
        $this->gate->protect($first, time() + 180, 'held-in-postgres');
        $this->gate->publishAvailability([['state' => 'open', 'available' => 2]], [
            'remaining' => 2,
            'holds' => ['held-in-postgres' => true],
            'at' => $this->gate->clock(),
        ]);
        $this->assertSame(1, $this->gate->poll($this->id())['position']);
        $this->assertSame(2, $this->gate->poll($this->id())['position']);
        $this->assertSame('full', $this->gate->poll($this->id())['state']);
        $this->assertTrue($this->gate->allowed($this->gate->sign($first)));
    }

    public function test_fast_submission_cannot_reopen_a_slot_before_the_snapshot_acknowledges_it(): void
    {
        $this->gate->prepare([]);
        $this->gate->publishAvailability([['state' => 'open', 'available' => 2]], ['remaining' => 2, 'holds' => [], 'at' => 1]);
        $first = $this->id();
        $waiter = $this->id();
        $this->gate->poll($first);
        $this->gate->poll($waiter);
        $this->gate->protect($first, time() + 180, 'fast-submission');
        $this->assertTrue($this->gate->release($first, 'fast-submission'));
        $outside = $this->id();
        $this->assertSame('full', $this->gate->poll($outside)['state']);
        $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[12]));
        $this->redis->zadd($this->gate->keys()[12], ['fast-submission' => 1]);
        $this->gate->publishAvailability([['state' => 'open', 'available' => 1]]);
        $this->redis->del($this->gate->keys()[4]);
        $this->assertSame('admitted', $this->gate->poll($waiter)['state']);
        $this->assertEquals(0, $this->redis->zcard($this->gate->keys()[12]));
        $this->assertSame('full', $this->gate->poll($outside, true)['state']);
    }

    public function test_old_excess_waiters_return_outside_without_erasing_their_original_order(): void
    {
        $this->gate->prepare([]);
        $this->gate->poll($this->id());
        $waiters = [$this->id(), $this->id(), $this->id(), $this->id()];
        foreach ($waiters as $i => $id) {
            $this->redis->zadd($this->gate->keys()[1], [$id => $i + 50]);
            $this->redis->zadd($this->gate->keys()[2], [$id => (time() + 90) * 1000]);
        }
        $this->redis->set($this->gate->keys()[3], 53);
        $this->gate->publishAvailability([['state' => 'open', 'available' => 3]]);
        $this->assertSame('full', $this->gate->poll($waiters[3])['state']);
        $this->assertEquals(2, $this->redis->zcard($this->gate->keys()[1]));
        $this->assertSame('53', $this->redis->hget($this->gate->keys()[7], $waiters[3]));
        $this->assertSame(1, $this->gate->poll($waiters[0])['position']);
        $this->assertSame(2, $this->gate->poll($waiters[1])['position']);
    }

    public function test_vacant_form_positions_fill_to_forty_in_fifo_order(): void
    {
        config(['admission.limit' => 40]);
        $gate = new Admission(config('admission'), config('app.key'), $this->redis);
        $holds = array_fill_keys(array_map(fn($i) => 'hold-' . $i, range(1, 40)), time() + 180);
        $gate->prepare($holds);
        $gate->publishAvailability([['state' => 'open']], ['remaining' => 60, 'holds' => array_fill_keys(array_keys($holds), true), 'at' => $gate->clock()]);
        $waiters = [];
        for ($i = 0; $i < 60; $i++) {
            $waiters[] = $id = $this->id();
            $this->assertSame($i + 1, $gate->poll($id)['position']);
        }
        $this->assertSame('full', $gate->poll($this->id())['state']);
        foreach (array_slice(array_keys($holds), 20) as $hold) {
            $this->redis->zrem($gate->keys()[0], 'hold:' . $hold);
            unset($holds[$hold]);
        }
        $gate->publishAvailability([['state' => 'open']], ['remaining' => 80, 'holds' => array_fill_keys(array_keys($holds), true), 'at' => $gate->clock()]);
        $this->assertSame(40, $gate->poll($waiters[59])['position']);
        $this->assertEquals(40, $this->redis->zcard($gate->keys()[0]));
        $this->assertEquals(40, $this->redis->zcard($gate->keys()[1]));
        foreach (array_slice($waiters, 0, 20) as $id) {
            $this->assertTrue($gate->allowed($gate->sign($id)));
        }
        $this->assertFalse($gate->allowed($gate->sign($waiters[20])));
    }

    public function test_fresh_snapshot_releases_orphan_permission_and_admits_the_last_waiter(): void
    {
        $this->gate->prepare([]);
        $first = $this->id();
        $waiter = $this->id();
        $this->gate->poll($first);
        $this->assertSame(1, $this->gate->poll($waiter)['position']);
        $this->gate->protect($first, time() + 180, 'finished-hold');
        $this->gate->publishAvailability([['state' => 'open']], ['remaining' => 1, 'holds' => [], 'at' => $this->gate->clock() + 1]);
        $this->assertSame('admitted', $this->gate->poll($waiter)['state']);
        $this->assertFalse($this->gate->allowed($this->gate->sign($first)));
        $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[0]));
        $this->assertEquals(0, $this->redis->zcard($this->gate->keys()[1]));
    }

    public function test_postgres_holds_without_redis_binding_still_use_form_capacity(): void
    {
        config(['admission.limit' => 40]);
        $gate = new Admission(config('admission'), config('app.key'), $this->redis);
        $gate->prepare([]);
        $gate->publishAvailability([['state' => 'open']], ['remaining' => 60, 'holds' => array_fill_keys(range(1, 40), true), 'at' => $gate->clock()]);
        $this->assertSame('waiting', $gate->poll($this->id())['state']);
        $this->assertEquals(0, $this->redis->zcard($gate->keys()[0]));
    }

    public function test_old_snapshot_never_revokes_a_new_or_still_active_reservation(): void
    {
        $this->gate->prepare([]);
        $first = $this->id();
        $waiter = $this->id();
        $this->gate->poll($first);
        $this->gate->protect($first, time() + 180, 'new-hold');
        $this->gate->publishAvailability([['state' => 'open']], ['remaining' => 2, 'holds' => [], 'at' => 1]);
        $this->assertSame('waiting', $this->gate->poll($waiter)['state']);
        $this->gate->publishAvailability([['state' => 'open']], ['remaining' => 1, 'holds' => ['new-hold' => true], 'at' => $this->gate->clock() + 1]);
        $this->assertSame('waiting', $this->gate->poll($waiter)['state']);
        $this->assertTrue($this->gate->allowed($this->gate->sign($first)));
    }

    public function test_publisher_fills_the_last_position_after_expiry_without_a_waiter_poll(): void
    {
        [$institution,, $allocation] = $this->fixture(1);
        $this->gate->prepare([]);
        $first = $this->id();
        $waiter = $this->id();
        $this->gate->poll($first);
        $this->gate->poll($waiter);
        $this->withUnencryptedCookie(Admission::VISITOR, $this->gate->sign($first));
        $this->post('/reservasi', $this->input($institution, $allocation))->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $hold->update(['expires_at' => Registration::time()->subSecond()]);
        usleep(2000);
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertTrue($this->gate->allowed($this->gate->sign($waiter)));
        $this->assertFalse($this->gate->allowed($this->gate->sign($first)));
        $this->assertEquals(0, $this->redis->zcard($this->gate->keys()[1]));
        $this->withUnencryptedCookie(Admission::VISITOR, $this->gate->sign($waiter));
        $this->post('/reservasi', $this->input($institution, $allocation, 2))->assertSessionHasNoErrors();
        $last = Reservation::where('id', '!=', $hold->id)->sole();
        $this->post('/reservasi/' . $last->id . '/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->assertSame(1, Submission::count());
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 1, 'available' => 0], app(Registration::class)->counts($allocation));
    }

    public function test_legacy_orphan_is_reconciled_after_a_new_snapshot_without_resetting_fifo(): void
    {
        $this->gate->prepare(['old-ended-hold' => time() + 180]);
        $waiter = $this->id();
        $this->gate->poll($waiter);
        $order = $this->redis->hget($this->gate->keys()[7], $waiter);
        $this->gate->publishAvailability([['state' => 'open']], ['remaining' => 1, 'holds' => [], 'at' => $this->gate->clock() + 1]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->gate->fill();
            $this->assertTrue($this->gate->allowed($this->gate->sign($waiter)));
            $this->assertNull($this->redis->zscore($this->gate->keys()[0], 'hold:old-ended-hold'));
            $this->assertCount(0, DB::getQueryLog());
            $this->assertNotNull($order);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_owned_hold_from_a_closed_batch_is_preserved_and_still_counts_towards_limit(): void
    {
        [$institution, $batch, $allocation] = $this->fixture(1);
        $hold = app(Registration::class)->reserve($this->input($institution, $allocation), 'legacy-owner');
        $batch->update(['status' => 'closed']);
        $newBatch = $batch->replicate();
        $newBatch->fill(['name' => 'Batch Baru Uji', 'status' => 'open'])->save();
        $newAllocation = $allocation->replicate();
        $newAllocation->fill(['batch_id' => $newBatch->id, 'quota' => 10])->save();
        $this->gate->prepare([$hold->id => $hold->expires_at->getTimestamp() + 45]);
        $this->artisan('admission:refresh-status')->assertSuccessful();
        $this->assertSame('waiting', $this->gate->poll($this->id())['state']);
        $snapshot = app(Registration::class)->admissionSnapshot();
        $this->assertArrayHasKey($hold->id, $snapshot['holds']);
        $this->assertSame(10, $snapshot['remaining']);
    }

    public function test_resume_of_a_promoted_browser_does_not_return_idle(): void
    {
        $this->gate->prepare([]);
        $id = $this->id();
        $this->assertSame('admitted', $this->gate->poll($id)['state']);
        $this->assertSame('admitted', $this->gate->poll($id, true)['state']);
    }

    public function test_valid_reservation_restores_its_missing_permission_without_double_counting_legacy_hold(): void
    {
        $this->gate->prepare(['legacy-hold' => time() + 180]);
        $id = $this->id();
        $this->gate->protect($id, time() + 180, 'legacy-hold');
        $this->assertEquals(1, $this->redis->zcard($this->gate->keys()[0]));
        $this->assertTrue($this->gate->allowed($this->gate->sign($id)));
        $this->assertNull($this->redis->zscore($this->gate->keys()[0], 'hold:legacy-hold'));
        $this->gate->protect($id, time() - 1, 'expired-hold');
        $this->assertSame('legacy-hold', $this->redis->hget($this->gate->keys()[6], $id));
    }

    public function test_parallel_arrivals_never_exceed_forty_and_the_last_slot_is_claimed_once(): void
    {
        $this->assertSame('hakordia_test', DB::connection()->getDatabaseName());
        config(['admission.limit' => 40]);
        $gate = new Admission(config('admission'), config('app.key'), $this->redis);
        foreach ([80, 1] as $remaining) {
            $this->redis->del(...$gate->keys());
            $gate->prepare([]);
            $gate->publishAvailability([['state' => 'open', 'available' => $remaining]]);
            $jobs = [];
            $start = microtime(true) + 2;
            for ($worker = 0; $worker < 8; $worker++) {
                $input = ['settings' => config('admission'), 'visitors' => array_map(fn() => $this->id(), range(1, 10))];
                $process = new Process([PHP_BINARY, base_path('tests/Support/worker.php'), 'admissionPoll', base64_encode(json_encode($input)), (string) $start], base_path(), ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key')]);
                $process->setTimeout(20);
                $process->start();
                $jobs[] = $process;
            }
            foreach ($jobs as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            }
            $this->assertEquals(min(40, $remaining), $this->redis->zcard($gate->keys()[0]));
            $this->assertEquals(max(0, $remaining - 40), $this->redis->zcard($gate->keys()[1]));
            $this->assertSame('full', $gate->poll($this->id())['state']);
            $gate->fill();
            $this->assertEquals(min(40, $remaining), $this->redis->zcard($gate->keys()[0]));
        }
    }

    public function test_script_cache_miss_falls_back_once_but_other_redis_errors_fail_closed(): void
    {
        $client = \Mockery::mock(Client::class);
        $client->shouldReceive('evalsha')->once()->andThrow(new ServerException('NOSCRIPT missing script'));
        $client->shouldReceive('eval')->once()->andReturn(['waiting', 0, 1]);
        $gate = new Admission(config('admission'), config('app.key'), $client);
        $this->assertSame(1, $gate->poll($this->id())['position']);
        $broken = \Mockery::mock(Client::class);
        $broken->shouldReceive('evalsha')->once()->andThrow(new ServerException('NOAUTH authentication required'));
        $broken->shouldNotReceive('eval');
        $this->expectException(ServerException::class);
        (new Admission(config('admission'), config('app.key'), $broken))->poll($this->id());
    }
}
