<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\Batch;
use App\Models\Booth;
use App\Models\BoothEntry;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Pickup;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations,EventFixture;

    private function race(array $jobs): array
    {
        $this->assertSame('pgsql', config('database.default'));
        $db = config('database.connections.pgsql');
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'], 'NIK_HMAC_KEY' => config('event.nik_hmac_key'), 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        foreach ($jobs as &$job) {
            if ($job[0] === 'confirm') {
                $job[1]['reviewer'] = $this->reviewer()->id;
            }
        }
        unset($job);
        $start = microtime(true) + 2;
        $processes = array_map(function ($job) use ($env, $start) {
            $p = new Process([PHP_BINARY, base_path('tests/Support/worker.php'), $job[0], base64_encode(json_encode($job[1])), (string) $start], base_path(), $env);
            $p->setTimeout(30);
            $p->start();

            return $p;
        }, $jobs);

        return array_map(function ($p) {
            $p->wait();
            $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());

            return json_decode($p->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        }, $processes);
    }

    public function test_concurrent_public_claims_leave_manual_slots_untouched(): void
    {
        [$i, , $a] = $this->fixture(15);
        $a->update(['manual_slots' => 14]);
        $jobs = [];
        foreach (range(1, 8) as $n) {
            $jobs[] = ['reserve', ['input' => $this->input($i, $a, $n), 'owner' => 'public-'.$n]];
        }
        $results = $this->race($jobs);
        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])));
        $this->assertSame(1, Reservation::count());
        $this->assertSame(1, DB::table('bib_numbers')->whereNotNull('reservation_id')->count());
        $this->assertSame(14, $a->fresh()->manual_slots);
        $this->assertSame(['issued' => 0, 'held' => 1, 'pending' => 0, 'available' => 0], app(Registration::class)->counts($a));
    }

    public function test_cancellation_and_last_slot_claims_restore_capacity_only_once_without_reusing_bib(): void
    {
        [$i, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $i, 5);
        $a = $allocations[1];
        $a->update(['quota' => 1]);
        $s = app(Registration::class);
        $submission = $s->submitInvitation([...$this->input($i, $a), ...$this->answers()], 'owner', $grant);
        $ticket = $s->approve($submission->id, $this->reviewer());
        $cancel = ['cancelTicket', ['id' => $ticket->id, 'reviewer' => $this->reviewer()->id]];
        $results = $this->race([$cancel, $cancel,
            ['reserve', ['input' => $this->input($i, $a, 2), 'owner' => 'other-2', 'grant' => $grant]],
            ['reserve', ['input' => $this->input($i, $a, 3), 'owner' => 'other-3', 'grant' => $grant]],
        ]);
        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertSame('cancelled', $ticket->fresh()->status);
        $this->assertSame(1, Audit::where('action', 'ticket.cancelled')->count());
        $counts = $s->counts($a);
        $this->assertSame(1, $counts['held'] + $counts['available']);
        if ($counts['available']) {
            $s->reserve($this->input($i, $a, 4), 'other-4', $grant);
        }
        $this->assertSame(1, $s->counts($a)['held']);
        $this->assertDatabaseHas('bib_numbers', ['reservation_id' => $ticket->reservation_id, 'bib' => $ticket->bib]);
        $this->assertSame(2, DB::table('bib_numbers')->count());
        $this->assertSame(4, $invitation->fresh()->counts(Registration::time())['available']);
    }

    public function test_public_cancellation_and_last_slot_claims_do_not_oversell_or_reuse_bib(): void
    {
        [$i, , $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $ticket = $this->issue($service, $hold->id, 'owner', $this->answers());
        $cancel = ['cancelTicket', ['id' => $ticket->id, 'reviewer' => $this->reviewer()->id]];
        $results = $this->race([$cancel, $cancel,
            ['reserve', ['input' => $this->input($i, $a, 2), 'owner' => 'other-2']],
            ['reserve', ['input' => $this->input($i, $a, 3), 'owner' => 'other-3']],
        ]);
        $this->assertTrue($results[0]['ok']);
        $this->assertTrue($results[1]['ok']);
        $this->assertSame('cancelled', $ticket->fresh()->status);
        $this->assertSame(1, Audit::where('action', 'ticket.cancelled')->count());
        $counts = $service->counts($a);
        $this->assertSame(1, $counts['held'] + $counts['available']);
        if ($counts['available']) {
            $service->reserve($this->input($i, $a, 4), 'other-4');
        }
        $this->assertSame(1, $service->counts($a)['held']);
        $this->assertDatabaseHas('bib_numbers', ['reservation_id' => $ticket->reservation_id, 'bib' => $ticket->bib]);
        $this->assertSame(2, DB::table('bib_numbers')->count());
    }

    public function test_cancelling_package_races_with_companion_pickup_without_cancelled_collected_ticket(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $s = app(Registration::class);
        $submission = $s->submitInvitation($this->pairPayload($i, $allocations[1]), 'owner', $grant);
        $ticket = $s->approve($submission->id, $this->reviewer());
        $child = $ticket->package()->where('id', '!=', $ticket->id)->sole();
        $results = $this->race([
            ['cancelTicket', ['id' => $ticket->id, 'reviewer' => $this->reviewer()->id]],
            ['collect', ['token' => $child->qr_token, 'user' => $this->reviewer()->id]],
        ]);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertSame(0, Pickup::whereIn('ticket_id', Ticket::where('status', 'cancelled')->select('id'))->count());
        $cancelled = $results[0]['ok'];
        $this->assertSame($cancelled ? 2 : 0, Ticket::where('status', 'cancelled')->count());
        $this->assertSame($cancelled ? 20 : 18, $s->counts($allocations[1])['available']);
        $this->assertSame($cancelled ? 0 : 1, Pickup::count());
    }

    public function test_concurrent_submissions_hold_one_slot_without_issuing_a_ticket(): void
    {
        [$i, , $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $job = ['submit', ['id' => $hold->id, 'owner' => 'owner', 'input' => $this->answers()]];
        $results = $this->race(array_fill(0, 8, $job));
        $this->assertCount(8, array_filter($results, fn ($result) => $result['ok']));
        $this->assertCount(1, array_unique(array_column($results, 'result')));
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('tickets', 0);
        $hold->update(['expires_at' => Registration::time()->subDay()]);
        $this->assertSame(0, $service->expire());
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 1, 'available' => 0], $service->counts($a));
        $this->assertDatabaseHas('bib_numbers', ['reservation_id' => $hold->id, 'bib' => '520001']);
    }

    public function test_concurrent_approvals_after_deadline_issue_one_ticket_and_one_audit(): void
    {
        [$i, $batch, $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $hold->update(['expires_at' => Registration::time()->subDay()]);
        $batch->update(['status' => 'closed']);
        $job = ['approve', ['id' => $submission->id, 'reviewer' => $this->reviewer()->id]];
        $results = $this->race(array_fill(0, 8, $job));
        $this->assertCount(8, array_filter($results, fn ($result) => $result['ok']));
        $this->assertCount(1, array_unique(array_column($results, 'result')));
        $this->assertSame('520001', Ticket::sole()->bib);
        $this->assertSame('M5 520001', Ticket::sole()->displayBib());
        $this->assertSame(1, Audit::where('action', 'submission.approved')->count());
        $this->assertSame(['issued' => 1, 'held' => 0, 'pending' => 0, 'available' => 0], $service->counts($a));
    }

    public function test_approval_rejection_and_last_slot_reservation_have_one_final_decision(): void
    {
        [$i, , $a] = $this->fixture(1);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($i, $a), 'owner');
        $submission = $service->submit($hold->id, 'owner', $this->answers());
        $decision = ['id' => $submission->id, 'reviewer' => $this->reviewer()->id];
        $this->race([['approve', $decision], ['reject', $decision], ['reserve', ['input' => $this->input($i, $a, 2), 'owner' => 'other']]]);
        $this->assertContains($submission->fresh()->status, ['valid', 'rejected']);
        $counts = $service->counts($a);
        $this->assertSame(0, $counts['pending']);
        $this->assertSame(1, $counts['issued'] + $counts['held'] + $counts['available']);
        $this->assertSame(1, Audit::whereIn('action', ['submission.approved', 'submission.rejected'])->count());
        $this->assertSame($submission->fresh()->status === 'valid' ? 1 : 0, Ticket::count());
        $this->assertLessThanOrEqual(1, DB::table('bib_numbers')->count());
    }

    public function test_concurrent_institution_imports_and_retries_create_one_normalized_name(): void
    {
        $this->fixture();
        $admin = $this->admin();
        $preview = ['id' => (string) Str::uuid(), 'user' => $admin->id, 'expires_at' => now()->addMinutes(30)->timestamp,
            'counts' => ['existing' => 0, 'duplicate' => 0, 'invalid' => 0],
            'rows' => [['name' => 'Dinas Satu Sintetis', 'status' => 'new'], ['name' => 'Dinas Dua Sintetis', 'status' => 'new']]];
        $paths = [];
        $save = function ($data) use (&$paths) {
            $path = 'institution-imports/'.$data['id'].'.json';
            Storage::disk('local')->put($path, json_encode($data, JSON_THROW_ON_ERROR));
            $paths[] = $path;
        };
        try {
            $save($preview);
            $results = $this->race(array_fill(0, 8, ['importInstitutions', ['preview' => $preview, 'user' => $admin->id]]));
            $this->assertCount(8, array_filter($results, fn ($result) => $result['ok']));
            $this->assertSame(1, Audit::where('action', 'institutions.imported')->count());
            Institution::where('name_key', 'dinas dua sintetis')->update(['active' => false]);
            $jobs = [];
            for ($n = 0; $n < 6; $n++) {
                $other = [...$preview, 'id' => (string) Str::uuid(), 'rows' => [['name' => ' DINAS   DUA Sintetis ', 'status' => 'new'], ['name' => 'Dinas Tiga Sintetis', 'status' => 'new']]];
                $save($other);
                $jobs[] = ['importInstitutions', ['preview' => $other, 'user' => $admin->id]];
            }
            $results = $this->race($jobs);
            $this->assertCount(6, array_filter($results, fn ($result) => $result['ok']));
            $this->assertSame(1, array_sum(array_map(fn ($result) => $result['result']['inserted'], $results)));
            $this->assertSame(3, Institution::where('name_key', 'like', 'dinas % sintetis')->count());
            $this->assertFalse(Institution::where('name_key', 'dinas dua sintetis')->sole()->active);
        } finally {
            Storage::disk('local')->delete($paths);
        }
    }

    public function test_cancellation_racing_with_confirmation_has_one_final_import_outcome(): void
    {
        $this->fixture();
        $admin = $this->admin();
        $preview = ['id' => (string) Str::uuid(), 'user' => $admin->id, 'expires_at' => now()->addMinutes(30)->timestamp,
            'counts' => ['existing' => 0, 'duplicate' => 0, 'invalid' => 0],
            'rows' => [['name' => 'Instansi Balapan Sintetis', 'status' => 'new']]];
        $path = 'institution-imports/'.$preview['id'].'.json';
        Storage::disk('local')->put($path, json_encode($preview, JSON_THROW_ON_ERROR));
        try {
            $results = $this->race([
                ['importInstitutions', ['preview' => $preview, 'user' => $admin->id]],
                ['cancelInstitutionImport', ['id' => $preview['id'], 'user' => $admin->id]],
            ]);
            $this->assertCount(1, array_filter($results, fn ($result) => $result['ok']));
            $imported = Audit::where('action', 'institutions.imported')->where('subject', $preview['id'])->exists();
            $cancelled = Audit::where('action', 'institutions.import_cancelled')->where('subject', $preview['id'])->exists();
            $this->assertNotSame($imported, $cancelled);
            $this->assertSame($imported ? 1 : 0, Institution::where('name_key', 'instansi balapan sintetis')->count());
            $this->assertSame($imported, Storage::disk('local')->exists($path));
        } finally {
            Storage::disk('local')->delete($path);
        }
    }

    public function test_simultaneous_booth_scans_and_retries_leave_one_current_display(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $operator = $this->admin();
        $first = $this->issue($service, $service->reserve($this->input($institution, $allocation, 1), 'one')->id, 'one', $this->answers());
        $second = $this->issue($service, $service->reserve($this->input($institution, $allocation, 2), 'two')->id, 'two', $this->answers());
        $booth = Booth::create(['name' => 'Scan bersamaan', 'display_token' => str_repeat('e', 64), 'display_hash' => hash('sha256', str_repeat('e', 64))]);
        $one = ['scanBooth', ['booth' => $booth->id, 'token' => $first->qr_token, 'key' => (string) Str::uuid(), 'user' => $operator->id]];
        $two = ['scanBooth', ['booth' => $booth->id, 'token' => $second->qr_token, 'key' => (string) Str::uuid(), 'user' => $operator->id]];
        $results = $this->race([$one, $one, $two, $two]);
        $this->assertCount(4, array_filter($results, fn ($result) => $result['ok']));
        $this->assertDatabaseCount('booth_entries', 2);
        $this->assertSame(1, BoothEntry::where('status', 'showing')->count());
        $this->assertSame(1, BoothEntry::where('status', 'done')->count());
        $this->assertSame($booth->fresh()->current_ticket_id, BoothEntry::where('status', 'showing')->sole()->ticket_id);
        $this->assertSame(2, Audit::where('action', 'booth.show')->count());
        $this->assertDatabaseCount('pickups', 0);
    }

    public function test_twelve_connections_compete_for_last_slot(): void
    {
        [$i,$b,$a] = $this->fixture(1);
        $jobs = [];
        for ($n = 1; $n <= 12; $n++) {
            $jobs[] = ['reserve', ['input' => $this->input($i, $a, $n), 'owner' => 'owner'.$n]];
        }
        $result = $this->race($jobs);
        $this->assertCount(1, array_filter($result, fn ($r) => $r['ok']));
        $this->assertSame(1, Reservation::where('status', 'held')->count());
    }

    public function test_same_nik_in_different_batches_and_sessions_has_one_hold(): void
    {
        [$i,$b,$a] = $this->fixture();
        $a2 = $a->replicate();
        $batch = Batch::findOrFail($a->batch_id)->replicate();
        $batch->name = 'Batch Uji Kedua';
        $batch->save();
        $a2->batch_id = $batch->id;
        $a2->save();
        $jobs = [];
        for ($n = 1; $n <= 8; $n++) {
            $jobs[] = ['reserve', ['input' => $this->input($i, $n % 2 ? $a : $a2), 'owner' => 'tab'.$n]];
        }
        $this->race($jobs);
        $this->assertSame(1, Reservation::where('status', 'held')->count());
    }

    public function test_public_reservations_without_institution_compete_for_the_last_bib(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $this->occupyBibs('public');
        $jobs = [];
        for ($n = 1; $n <= 10; $n++) {
            $input = $this->input($institution, $allocation, $n);
            unset($input['institution_id']);
            $jobs[] = ['reserve', ['input' => $input, 'owner' => 'public-bib'.$n]];
        }
        $result = $this->race($jobs);
        $this->assertCount(1, array_filter($result, fn ($response) => $response['ok']));
        $hold = Reservation::sole();
        $this->assertNull($hold->institution_id);
        $winner = collect($result)->search(fn ($response) => $response['ok']);
        $ticket = $this->issue(app(Registration::class), $hold->id, 'public-bib'.($winner + 1), $this->answers());
        $this->assertSame('529999', $ticket->bib);
        $this->assertSame(9999, DB::table('bib_numbers')->where('lane', 'public')->count());
        $this->assertSame('sold_out', app(Registration::class)->options()[0]['state']);
    }

    public function test_concurrent_confirmation_has_unique_bibs_and_retry_is_identical(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $jobs = [];
        $holds = [];
        for ($n = 1; $n <= 8; $n++) {
            $r = $s->reserve($this->input($i, $a, $n), 'owner'.$n);
            $holds[] = $r;
            $jobs[] = ['confirm', ['id' => $r->id, 'owner' => 'owner'.$n, 'input' => [...$this->answers(), 'gender' => $n % 2 ? 'Laki-laki' : 'Perempuan']]];
        }
        $jobs[] = $jobs[0];
        $result = $this->race($jobs);
        $this->assertCount(9, array_filter($result, fn ($r) => $r['ok']));
        $this->assertSame($result[0]['result'], $result[8]['result']);
        $this->assertSame(8, Ticket::count());
        $this->assertSame(4, Ticket::where('bib_code', 'M5')->count());
        $this->assertSame(4, Ticket::where('bib_code', 'F5')->count());
        $this->assertSame(8, DB::table('bib_numbers')->where('lane', 'public')->count());
        $this->assertSame(['520001', '520002', '520003', '520004', '520005', '520006', '520007', '520008'], Ticket::orderBy('bib')->pluck('bib')->all());
    }

    public function test_expiry_and_confirmation_have_one_consistent_outcome(): void
    {
        [$i,$b,$a] = $this->fixture(1);
        $s = app(Registration::class);
        $r = $s->reserve($this->input($i, $a), 'owner');
        $r->update(['expires_at' => Registration::time()->addSeconds(2)]);
        $this->race([['confirm', ['id' => $r->id, 'owner' => 'owner', 'input' => $this->answers()]], ['expire', []]]);
        $this->assertLessThanOrEqual(1, Ticket::count());
        $this->assertSame(0, $i->fresh()->last_bib);
        $this->assertSame(1, Ticket::count() + $s->counts($a)['available']);
    }

    public function test_concurrent_receivers_record_one_complete_receiver_without_overwriting(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $staff = [$this->admin(), $this->admin()];
        $jobs = [];
        for ($n = 1; $n <= 6; $n++) {
            $jobs[] = ['collect', ['token' => $ticket->qr_token, 'user' => $staff[$n % 2]->id, 'input' => [
                'collection_method' => 'representative', 'representative_name' => 'Wakil Sintetis '.$n,
                'representative_whatsapp' => '08987654321'.$n, 'representative_note' => 'Catatan '.$n,
            ]]];
        }
        $jobs[] = ['collect', ['token' => $ticket->qr_token, 'user' => $staff[0]->id, 'input' => ['collection_method' => 'self']]];
        $results = $this->race($jobs);
        $this->assertCount(7, array_filter($results, fn ($r) => $r['ok']));
        $this->assertSame([$ticket->id], array_values(array_unique(array_column($results, 'result'))));
        $this->assertDatabaseCount('pickups', 1);
        $this->assertSame(1, Audit::where('action', 'race_pack.collected')->count());
        $pickup = Pickup::sole();
        if ($pickup->collection_method === 'representative') {
            $n = substr($pickup->representative_data['name'], -1);
            $this->assertContains((int) $n, range(1, 6));
            $this->assertSame('08987654321'.$n, $pickup->representative_data['whatsapp']);
            $this->assertSame('Catatan '.$n, $pickup->staff_note);
            $this->assertSame($staff[(int) $n % 2]->id, $pickup->user_id);
        } else {
            $this->assertSame('self', $pickup->collection_method);
            $this->assertNull($pickup->representative_data);
        }
        $this->assertSame($pickup->receiver($ticket->name, true), Audit::where('action', 'race_pack.collected')->sole()->private_data);
    }

    public function test_two_staff_collect_once_and_booth_retry_is_single_entry(): void
    {
        [$i,$b,$a] = $this->fixture();
        $s = app(Registration::class);
        $u = $this->admin();
        $t = $this->issue($s, $s->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $this->race([['collect', ['token' => $t->qr_token, 'user' => $u->id]], ['collect', ['token' => $t->qr_token, 'user' => $u->id]]]);
        $this->assertSame(1, Pickup::count());
        $this->assertSame(1, Audit::where('action', 'race_pack.collected')->count());
        $booth = Booth::create(['name' => 'Concurrent booth', 'display_token' => str_repeat('c', 64), 'display_hash' => hash('sha256', str_repeat('c', 64))]);
        $job = ['enqueue', ['booth' => $booth->id, 'token' => $t->qr_token, 'key' => (string) Str::uuid()]];
        $this->race([$job, $job]);
        $this->assertSame(1, BoothEntry::count());
        $this->assertNull($booth->fresh()->current_ticket_id);
    }

    public function test_twelve_connections_compete_for_last_invitation_use_across_three_categories(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 1);
        $jobs = [];
        for ($n = 1; $n <= 12; $n++) {
            $jobs[] = ['reserve', ['input' => $this->input($institution, $allocations[$n % 3], $n), 'owner' => 'invitation'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($result) => $result['ok']));
        $this->assertSame(['issued' => 0, 'held' => 1, 'pending' => 0, 'available' => 0], $invitation->counts(Registration::time()));
        $this->assertSame(0, $institution->fresh()->last_bib);
    }

    public function test_two_invitation_links_cannot_oversell_last_category_slot(): void
    {
        [$institution, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 10);
        [, , $otherGrant] = $this->invitationFixture($batch, $institution, 10);
        $allocations[0]->update(['quota' => 1]);
        $jobs = [];
        for ($n = 1; $n <= 12; $n++) {
            $jobs[] = ['reserve', ['input' => $this->input($institution, $allocations[0], $n), 'owner' => 'category'.$n, 'grant' => $n % 2 ? $grant : $otherGrant]];
        }
        $this->assertCount(1, array_filter($this->race($jobs), fn ($result) => $result['ok']));
        $this->assertSame(['issued' => 0, 'held' => 1, 'pending' => 0, 'available' => 0], app(Registration::class)->counts($allocations[0]));
    }

    public function test_public_and_invited_confirmations_use_separate_sequences_and_retries(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 4);
        $service = app(Registration::class);
        $jobs = [];
        for ($n = 1; $n <= 8; $n++) {
            $hold = $service->reserve($this->input($institution, $n <= 4 ? $public : $allocations[$n % 3], $n), 'mixed'.$n, $n <= 4 ? null : $grant);
            $jobs[] = ['confirm', ['id' => $hold->id, 'owner' => 'mixed'.$n, 'input' => $this->answers()]];
        }
        $jobs[] = $jobs[0];
        $results = $this->race($jobs);
        $this->assertCount(9, array_filter($results, fn ($result) => $result['ok']));
        $this->assertSame($results[0]['result'], $results[8]['result']);
        $this->assertSame(['520001', '520002', '520003', '520004', '530001', '530002', '530003', '530004'], Ticket::orderBy('bib')->pluck('bib')->all());
        $this->assertSame(['issued' => 4, 'held' => 0, 'pending' => 0, 'available' => 0], $invitation->counts(Registration::time()));
    }

    public function test_same_nik_competing_across_public_and_invitation_has_one_hold(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 10);
        $jobs = [];
        for ($n = 1; $n <= 8; $n++) {
            $jobs[] = ['reserve', ['input' => $this->input($institution, $n % 2 ? $public : $allocations[0]), 'owner' => 'mixed-nik'.$n, 'grant' => $n % 2 ? null : $grant]];
        }
        $this->assertCount(1, array_filter($this->race($jobs), fn ($result) => $result['ok']));
        $this->assertDatabaseCount('identities', 1);
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_invitation_hold_expiry_confirmation_and_new_reservation_preserve_limit(): void
    {
        [$institution, $batch] = $this->fixture();
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 1);
        $hold = app(Registration::class)->reserve($this->input($institution, $allocations[0]), 'old', $grant);
        $hold->update(['expires_at' => Registration::time()->addSeconds(2)]);
        $this->race([
            ['confirm', ['id' => $hold->id, 'owner' => 'old', 'input' => $this->answers()]],
            ['expire', []],
            ['reserve', ['input' => $this->input($institution, $allocations[1], 2), 'owner' => 'new', 'grant' => $grant]],
        ]);
        $counts = $invitation->counts(Registration::time());
        $this->assertLessThanOrEqual(1, $counts['issued'] + $counts['held']);
        $this->assertSame(1, $counts['issued'] + $counts['held'] + $counts['available']);
        $this->assertSame(Ticket::count(), $institution->fresh()->last_bib);
    }

    public function test_admin_special_booking_races_automatic_assignment_without_overwriting_any_number(): void
    {
        [$institution, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $institution, 20);
        $this->actingAs($this->admin());
        $drafts = [];
        foreach ([101, 102] as $nik) {
            $this->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Penerima Khusus Sintetis', 'institution_name' => $institution->name, 'institution_id' => $institution->id])->assertSessionHasNoErrors();
            $drafts[] = Invitation::whereNotNull('draft_data')->latest('id')->firstOrFail();
        }
        $jobs = array_map(fn ($d) => ['book', ['draft' => $d->id, 'number' => 1]], $drafts);
        for ($n = 1; $n <= 6; $n++) {
            $jobs[] = ['reserve', ['input' => $this->input($institution, $allocations[0], $n), 'owner' => 'auto'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertLessThanOrEqual(1, count(array_filter(array_slice($results, 0, 2), fn ($r) => $r['ok'])));
        $this->assertCount(6, array_filter(array_slice($results, 2), fn ($r) => $r['ok']));
        $this->assertSame(1, DB::table('bib_numbers')->where('bib', '530001')->count());
        $this->assertSame(6, Reservation::count());
        $this->assertSame(6, DB::table('bib_numbers')->whereNotNull('reservation_id')->count());
    }

    public function test_repeated_personal_invitation_reservations_and_confirmations_use_one_special_bib(): void
    {
        [$institution, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch, $institution);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Penerima Khusus Sintetis', 'institution_name' => $institution->name, 'institution_id' => $institution->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $job = ['reserve', ['input' => $this->input($institution, $allocations[0], 100), 'owner' => 'personal', 'grant' => ['id' => $draft->id, 'token_hash' => $draft->token_hash]]];
        $results = $this->race(array_fill(0, 8, $job));
        $this->assertCount(8, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('reservations', 1);
        $hold = Reservation::sole();
        $results = $this->race(array_fill(0, 8, ['confirm', ['id' => $hold->id, 'owner' => 'personal', 'input' => $this->answers()]]));
        $this->assertCount(8, array_filter($results, fn ($r) => $r['ok']));
        $this->assertCount(1, array_unique(array_column($results, 'result')));
        $this->assertSame('530001', Ticket::sole()->bib);
        $this->assertDatabaseCount('bib_numbers', 1);
    }

    public function test_distinct_niks_compete_for_one_personal_link_across_categories(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch, $i);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Penerima Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $grant = ['id' => $draft->id, 'token_hash' => $draft->token_hash];
        $jobs = [];
        foreach (range(1, 8) as $n) {
            $jobs[] = ['reserve', ['input' => $this->input($i, $allocations[$n % 3], $n), 'owner' => 'recipient'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('identities', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        $this->assertNull($draft->fresh()->draft_identity_id);
        $this->assertSame(0, $draft->fresh()->counts(Registration::time())['available']);
        $this->assertSame('530001', DB::table('bib_numbers')->sole()->bib);
    }

    public function test_repeated_untimed_invitation_submission_creates_one_pending_record(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $input = [...$this->input($i, $allocations[0]), ...$this->answers()];
        $results = $this->race(array_fill(0, 8, ['submitInvitation', ['input' => $input, 'owner' => 'same', 'grant' => $grant]]));
        $this->assertCount(8, array_filter($results, fn ($r) => $r['ok']));
        $this->assertCount(1, array_unique(array_column($results, 'result')));
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('identities', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        $this->assertSame('submitted', Reservation::sole()->status);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_distinct_untimed_submissions_compete_for_last_allocation_slot(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 20);
        $allocations[0]->update(['quota' => 1]);
        $jobs = [];
        foreach (range(1, 8) as $n) {
            $jobs[] = ['submitInvitation', ['input' => [...$this->input($i, $allocations[0], $n), ...$this->answers()], 'owner' => 'submit'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('identities', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 1, 'available' => 0], app(Registration::class)->counts($allocations[0]));
    }

    public function test_personal_untimed_submissions_across_categories_claim_one_special_bib(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch, $i);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Penerima Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $grant = ['id' => $draft->id, 'token_hash' => $draft->token_hash];
        $jobs = [];
        foreach (range(1, 8) as $n) {
            $jobs[] = ['submitInvitation', ['input' => [...$this->input($i, $allocations[$n % 3], $n), ...$this->answers()], 'owner' => 'personal'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertSame(Reservation::sole()->identity_id, $draft->fresh()->draft_identity_id);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'invitation_id' => $draft->id, 'reservation_id' => Reservation::sole()->id]);
        $this->assertSame(0, Reservation::where('status', 'held')->count());
    }

    private function pairPayload($institution, $allocation, int $number = 1): array
    {
        return [...$this->input($institution, $allocation, $number), ...$this->answers(), 'has_companion' => true, 'is_disabled' => true, 'companion' => [...$this->answers(), 'nik' => str_pad((string) ($number + 1000), 16, '0', STR_PAD_LEFT), 'whatsapp' => '081234567890', 'name' => 'Pendamping Sintetis', 'gender' => 'Perempuan']];
    }

    public function test_pair_submission_and_approval_retries_create_only_two_tickets(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $job = ['submitInvitation', ['input' => $this->pairPayload($i, $allocations[1]), 'owner' => 'pair', 'grant' => $grant]];
        $results = $this->race(array_fill(0, 8, $job));
        $this->assertCount(8, array_filter($results, fn ($r) => $r['ok']));
        $this->assertCount(1, array_unique(array_column($results, 'result')));
        $this->assertDatabaseCount('submissions', 2);
        $this->assertDatabaseCount('identities', 2);
        $this->assertDatabaseCount('bib_numbers', 2);
        $members = Submission::all();
        $jobs = [];
        foreach (range(0, 7) as $n) {
            $jobs[] = ['approve', ['id' => $members[$n % 2]->id, 'reviewer' => $this->reviewer()->id]];
        }
        $results = $this->race($jobs);
        $this->assertCount(8, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('tickets', 2);
        $this->assertSame(2, Ticket::distinct('qr_token')->count('qr_token'));
        $this->assertSame(['M2 70001', 'F2 70002'], Ticket::orderBy('bib')->get()->map->displayBib()->all());
        $this->assertSame(2, Audit::where('action', 'submission.approved')->count());
    }

    public function test_pairs_compete_for_last_two_slots_without_partial_submission(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 20);
        $allocations[0]->update(['quota' => 2]);
        $jobs = [];
        foreach (range(1, 6) as $n) {
            $jobs[] = ['submitInvitation', ['input' => $this->pairPayload($i, $allocations[0], $n), 'owner' => 'pair'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('submissions', 2);
        $this->assertDatabaseCount('identities', 2);
        $this->assertDatabaseCount('bib_numbers', 2);
        $this->assertSame(1, Reservation::whereNotNull('parent_reservation_id')->count());
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 2, 'available' => 0], app(Registration::class)->counts($allocations[0]));
    }

    public function test_pair_approval_and_rejection_race_has_one_decision_for_both_people(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        app(Registration::class)->submitInvitation($this->pairPayload($i, $allocations[0]), 'pair', $grant);
        $members = Submission::all();
        $jobs = [];
        foreach (range(0, 7) as $n) {
            $jobs[] = [$n % 2 ? 'reject' : 'approve', ['id' => $members[$n % 2]->id, 'reviewer' => $this->reviewer()->id]];
        }
        $this->race($jobs);
        $this->assertSame(1, Submission::distinct('status')->count('status'));
        $status = $members[0]->fresh()->status;
        $this->assertContains($status, ['valid', 'rejected']);
        $this->assertDatabaseCount('tickets', $status === 'valid' ? 2 : 0);
        $this->assertDatabaseCount('bib_numbers', $status === 'valid' ? 2 : 0);
        $this->assertSame(2, Audit::whereIn('action', ['submission.approved', 'submission.rejected'])->count());
    }

    public function test_personal_invitation_accepts_one_pair_under_competing_distinct_niks(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch, $i);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Penerima Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $grant = ['id' => $draft->id, 'token_hash' => $draft->token_hash];
        $jobs = [];
        foreach (range(1, 6) as $n) {
            $jobs[] = ['submitInvitation', ['input' => $this->pairPayload($i, $allocations[0], $n), 'owner' => 'personal-pair'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($r) => $r['ok']));
        $this->assertDatabaseCount('submissions', 2);
        $this->assertDatabaseCount('identities', 2);
        $root = Reservation::whereNull('parent_reservation_id')->sole();
        $this->assertSame($root->identity_id, $draft->fresh()->draft_identity_id);
        $this->assertSame(2, $draft->fresh()->max_uses);
        $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'invitation_id' => $draft->id, 'reservation_id' => $root->id]);
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 2, 'available' => 18], app(Registration::class)->counts($allocations[0]));
    }

    public function test_disability_and_companions_allocate_one_shared_sequence_under_concurrent_submissions(): void
    {
        [$i, $batch] = $this->fixture();
        DB::table('bib_series')->where('lane', 'internal')->update(['prefix' => '9']);
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 20);
        $jobs = [];
        foreach (range(1, 8) as $n) {
            $input = $n % 2 ? [...$this->input($i, $allocations[1], $n), ...$this->answers(), 'is_disabled' => true] : $this->pairPayload($i, $allocations[1], $n);
            $jobs[] = ['submitInvitation', ['input' => $input, 'owner' => 'mixed'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(8, array_filter($results, fn ($result) => $result['ok']));
        $this->assertDatabaseCount('submissions', 12);
        $this->assertDatabaseCount('bib_numbers', 12);
        $this->assertSame(range(1, 12), DB::table('bib_numbers')->where('lane', 'inclusive')->orderBy('number')->pluck('number')->all());
        $this->assertSame(0, DB::table('bib_numbers')->where('lane', 'internal')->count());
        $this->assertSame(4, Reservation::whereNotNull('parent_reservation_id')->where('bib_lane', 'inclusive')->count());
        $this->assertSame(['issued' => 0, 'held' => 0, 'pending' => 12, 'available' => 8], app(Registration::class)->counts($allocations[1]));
    }

    public function test_pairs_compete_for_last_two_shared_bib_numbers_without_partial_records(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 20);
        $this->occupyBibs('inclusive', 9997);
        $jobs = [];
        foreach (range(1, 6) as $n) {
            $jobs[] = ['submitInvitation', ['input' => $this->pairPayload($i, $allocations[1], $n), 'owner' => 'shared-pair'.$n, 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(1, array_filter($results, fn ($result) => $result['ok']));
        $this->assertDatabaseCount('reservations', 2);
        $this->assertDatabaseCount('submissions', 2);
        $this->assertDatabaseCount('identities', 2);
        $this->assertDatabaseCount('bib_numbers', 9999);
        $this->assertSame(0, DB::table('bib_numbers')->where('lane', 'internal')->count());
        $this->assertSame(2, Reservation::where('bib_lane', 'inclusive')->count());
    }

    public function test_special_booking_races_shared_automatic_numbering_without_losing_the_reserved_ordinal(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i, 10);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Nomor Khusus Sintetis', 'institution_id' => $i->id])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $results = $this->race([
            ['book', ['draft' => $draft->id, 'number' => 1]],
            ['submitInvitation', ['input' => [...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true], 'owner' => 'shared-auto', 'grant' => $grant]],
        ]);
        $this->assertTrue($results[1]['ok']);
        $this->assertDatabaseCount('submissions', 1);
        if ($results[0]['ok']) {
            $this->assertDatabaseHas('bib_numbers', ['number' => 1, 'invitation_id' => $draft->id, 'reservation_id' => null]);
            $this->assertDatabaseHas('bib_numbers', ['bib' => '70002', 'invitation_id' => null]);
            app(Registration::class)->submitInvitation([...$this->input($i, $allocations[1], 2), ...$this->answers(), 'is_disabled' => true], 'shared-special', ['id' => $draft->id, 'token_hash' => $draft->token_hash]);
            $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'invitation_id' => $draft->id, 'lane' => 'inclusive']);
        } else {
            $this->assertDatabaseHas('bib_numbers', ['bib' => '70001', 'invitation_id' => null]);
            $this->assertSame(0, DB::table('bib_numbers')->where('invitation_id', $draft->id)->count());
        }
    }

    public function test_concurrent_name_edits_on_one_personal_submission_keep_one_final_name(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch, $i);
        $this->actingAs($this->admin())->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'name' => 'Nama Admin Sintetis', 'institution_id' => $i->id, 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $grant = ['id' => $draft->id, 'token_hash' => $draft->token_hash];
        $names = ['Nama Peserta Pertama', 'Nama Peserta Kedua'];
        $jobs = [];
        foreach ($names as $name) {
            $jobs[] = ['submitInvitation', ['input' => [...$this->input($i, $allocations[1]), ...$this->answers(), 'name' => $name], 'owner' => 'same-recipient', 'grant' => $grant]];
        }
        $results = $this->race($jobs);
        $this->assertCount(2, array_filter($results, fn ($result) => $result['ok']));
        $this->assertSame($results[0]['result'], $results[1]['result']);
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        $final = Submission::sole();
        $this->assertContains($final->name, $names);
        $this->assertSame($final->name, $final->private_data['name']);
        $this->assertSame($final->name, $draft->fresh()->name);
        $this->assertSame($final->name, $draft->fresh()->draft_data['name']);
    }

    public function test_concurrent_guardian_uploads_keep_only_the_winning_public_and_pair_documents(): void
    {
        [$i, $batch, $a] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $hold = app(Registration::class)->reserve($this->input($i, $a), 'public-owner');
        $directory = sys_get_temp_dir().'/guardian-concurrency-'.Str::uuid();
        mkdir($directory, 0700);
        $source = $directory.'/source.pdf';
        file_put_contents($source, "%PDF-1.4\nSurat sintetis untuk tes concurrency.\n%%EOF");
        $disk = Storage::build(['driver' => 'local', 'root' => $directory]);
        try {
            $files = ['guardian_source' => $source, 'guardian_directory' => $directory];
            $public = ['submit', [...$files, 'id' => $hold->id, 'owner' => 'public-owner', 'input' => [...$this->answers(), 'birth_date' => '2010-01-01']]];
            $pair = ['submitInvitation', [...$files, 'owner' => 'invited-owner', 'grant' => $grant, 'input' => [...$this->input($i, $allocations[1], 2), ...$this->answers(), 'birth_date' => '2010-01-01', 'is_disabled' => true, 'has_companion' => true, 'companion' => [...$this->answers(), 'birth_date' => '2011-01-01', 'nik' => '0000000000000003', 'whatsapp' => '081234567892']]]];
            $results = $this->race([$public, $public, $pair, $pair]);
            $this->assertCount(4, array_filter($results, fn ($result) => $result['ok']));
            $this->assertSame($results[0]['result'], $results[1]['result']);
            $this->assertSame($results[2]['result'], $results[3]['result']);
            $this->assertDatabaseCount('submissions', 3);
            $this->assertDatabaseCount('bib_numbers', 3);
            $this->assertCount(3, $disk->files('guardian-consents'));
            foreach (Submission::all() as $submission) {
                $this->assertTrue($disk->exists($submission->private_data['guardian_document']['path']));
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
