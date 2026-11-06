<?php

namespace Tests\Feature;

use App\Models\Booth;
use App\Models\Ticket;
use App\Services\BibNumbers;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class BibCodeTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_gender_and_category_codes_share_the_same_invitation_sequence(): void
    {
        [$institution, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, null, 6);
        $service = app(Registration::class);
        $number = 0;
        foreach (['Laki-laki' => 'M', 'Perempuan' => 'F'] as $gender => $letter) {
            foreach ([1 => '5', 2 => '2', 3 => '2'] as $activity => $code) {
                $number++;
                $hold = $service->reserve($this->input($institution, $allocations[$activity - 1], $number), 'owner'.$number, $grant);
                $submission = $service->submit($hold->id, 'owner'.$number, [...$this->answers(), 'gender' => $gender]);
                $this->assertSame(0, Ticket::where('reservation_id', $hold->id)->count());
                $ticket = $service->approve($submission->id, $this->reviewer());
                $this->assertSame($letter.$code.' 53000'.$number, $ticket->displayBib());
                $this->assertSame('53000'.$number, $ticket->bib);
                $this->assertSame($ticket->id, $service->approve($submission->id, $this->reviewer())->id);
                $this->assertSame($ticket->qr_token, $ticket->fresh()->qr_token);
                $this->assertDatabaseHas('bib_numbers', ['reservation_id' => $hold->id, 'bib' => $ticket->bib]);
            }
        }
        $this->assertDatabaseCount('tickets', 6);
        $this->assertSame('M2', BibNumbers::participantCode('Laki-laki', 3));
        $this->assertNull(BibNumbers::participantCode('Tidak diketahui', 1));
        $this->assertNull(BibNumbers::participantCode('Perempuan', 4));
    }

    public function test_special_bib_and_public_prefix_keep_their_original_numbers(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        DB::table('bib_series')->where('lane', 'public')->update(['prefix' => '00123456']);
        [$invitation, , $grant, $allocations] = $this->invitationFixture($batch, null, 1);
        $service = app(Registration::class);
        $service->locked(fn () => app(BibNumbers::class)->book($invitation, 1));
        $first = $this->issue($service, $service->reserve($this->input($institution, $public), 'public')->id, 'public', $this->answers());
        $this->assertSame('M5 001234560001', $first->displayBib());
        $special = $this->issue($service, $service->reserve($this->input($institution, $allocations[1], 2), 'invited', $grant)->id, 'invited', [...$this->answers(), 'gender' => 'Perempuan']);
        $this->assertSame('F2 530001', $special->displayBib());
        $this->assertDatabaseHas('bib_numbers', ['bib' => '530001', 'invitation_id' => $invitation->id]);
        $this->get('/tiket/'.$first->access_token.'/unduh')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_ticket_lookup_admin_search_export_and_booth_use_the_same_label(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($institution, $allocation), 'owner')->id, 'owner', [...$this->answers(), 'gender' => 'Perempuan']);
        $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $p) => $p->where('ticket.bib', 'F5 520001'));
        $this->post('/cek-tiket', ['nik' => $this->input($institution, $allocation)['nik']])->assertSessionHasNoErrors();
        $this->get('/cek-tiket')->assertInertia(fn (Assert $p) => $p->where('result.ticket.bib', 'F5 520001'));
        $this->actingAs($this->reviewer());
        foreach (['F5 520001', 'f5', '520001'] as $search) {
            $this->get('/admin/peserta?'.http_build_query(['q' => $search]))->assertInertia(fn (Assert $p) => $p->has('tickets.data', 1)->where('tickets.data.0.bib', 'F5 520001')->missing('tickets.data.0.private_data'));
        }
        $this->get('/admin/peserta?q=M5')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 0));
        $this->getJson('/admin/peserta/'.$ticket->id)->assertJsonPath('bib', 'F5 520001');
        $this->postJson('/petugas/race-pack/scan', ['token' => $ticket->qr_token])->assertJsonPath('bib', 'F5 520001');
        $booth = Booth::create(['name' => 'Booth kode sintetis', 'display_token' => str_repeat('f', 64), 'display_hash' => hash('sha256', str_repeat('f', 64)), 'current_ticket_id' => $ticket->id]);
        $this->getJson('/display/'.$booth->display_token.'/state')->assertJsonPath('current.bib', 'F5 520001')->assertJsonMissingPath('current.gender');
        $this->assertSame('F5 520001', app(Operations::class)->preview($ticket)['bib']);
    }

    public function test_approval_rejects_unknown_gender_without_issuing_or_releasing_the_claim(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $submission = $service->submit($hold->id, 'owner', [...$this->answers(), 'gender' => 'Tidak diketahui']);
        try {
            $service->approve($submission->id, $this->reviewer());
            $this->fail('Gender tidak dikenal diberi kode BIB.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('tickets', 0);
            $this->assertSame('pending', $submission->fresh()->status);
            $this->assertDatabaseHas('bib_numbers', ['bib' => '520001', 'reservation_id' => $hold->id]);
        }
    }

    public function test_parade_code_migration_changes_only_temporary_codes_and_keeps_numbers_qr_and_other_data(): void
    {
        [$institution, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, null, 6);
        $service = app(Registration::class);
        $tickets = [];
        foreach (['Laki-laki', 'Perempuan', 'Laki-laki', 'Perempuan', 'Laki-laki'] as $n => $gender) {
            $allocation = $allocations[$n === 4 ? 1 : 2];
            $owner = 'parade'.$n;
            $tickets[] = $this->issue($service, $service->reserve($this->input($institution, $allocation, $n + 1), $owner, $grant)->id, $owner, [...$this->answers(), 'gender' => $gender]);
        }
        foreach ([0 => 'M1', 1 => 'F1', 3 => null, 4 => 'M1'] as $n => $old) {
            DB::table('tickets')->where('id', $tickets[$n]->id)->update(['bib_code' => $old]);
        }
        $before = DB::table('tickets')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('bib_code')->all())->all();
        $numbers = DB::table('bib_numbers')->orderBy('bib')->get()->toJson();
        $migration = require database_path('migrations/2026_11_06_000017_use_2k_bib_code_for_integrity_parade.php');
        $migration->up();
        foreach ([0 => 'M2', 1 => 'F2', 2 => 'M2', 3 => null, 4 => 'M1'] as $n => $code) {
            $this->assertSame($code, $tickets[$n]->fresh()->bib_code);
        }
        $after = DB::table('tickets')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('bib_code')->all())->all();
        $this->assertSame($before, $after);
        $this->assertSame($numbers, DB::table('bib_numbers')->orderBy('bib')->get()->toJson());
        $state = DB::table('tickets')->orderBy('id')->get()->toJson();
        $migration->up();
        $this->assertSame($state, DB::table('tickets')->orderBy('id')->get()->toJson());
        $this->get('/tiket/'.$tickets[0]->access_token)->assertInertia(fn (Assert $p) => $p->where('ticket.bib', 'M2 530001'));
        $this->actingAs($this->reviewer())->get('/admin/peserta?q=M2%20530001')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 1)->where('tickets.data.0.bib', 'M2 530001'));
        $this->postJson('/petugas/race-pack/scan', ['token' => $tickets[0]->qr_token])->assertJsonPath('bib', 'M2 530001');
        $this->assertSame('M2 530001', app(Operations::class)->poster($tickets[0]->fresh())['bib']);
    }

    public function test_backfill_preserves_every_existing_value_and_unknown_gender_has_no_guessed_code(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $known = $this->issue($service, $service->reserve($this->input($institution, $allocation), 'known')->id, 'known', [...$this->answers(), 'gender' => 'Perempuan']);
        $unknown = $this->issue($service, $service->reserve($this->input($institution, $allocation, 2), 'unknown')->id, 'unknown', $this->answers());
        $unknown->update(['private_data' => collect($this->answers())->except('gender')->all()]);
        $migration = require database_path('migrations/2026_11_05_000011_add_ticket_bib_codes.php');
        $migration->down();
        $before = DB::table('tickets')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $migration->up();
        $after = DB::table('tickets')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('bib_code')->all())->all();
        $this->assertSame($before, $after);
        $this->assertSame('F5 520001', $known->fresh()->displayBib());
        $this->assertSame('520002', $unknown->fresh()->displayBib());
        $this->assertSame($known->qr_token, $known->fresh()->qr_token);
        $this->assertSame($known->access_token, $known->fresh()->access_token);
    }
}
