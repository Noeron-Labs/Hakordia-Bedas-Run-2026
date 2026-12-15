<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Institution;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class ParticipantFilterTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    public function test_master_options_are_paginated_searchable_and_include_used_inactive_institutions_only_for_admin(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $a = $allocations[0];
        $s = app(Registration::class);
        $s->submit($s->reserve($this->input($i, $a), 'owner', $grant)->id, 'owner', $this->answers());
        $i->update(['name' => 'Riwayat Instansi Sintetis', 'active' => false]);
        Institution::create(['name' => 'Tidak terpakai nonaktif', 'active' => false]);
        for ($n = 1; $n <= 25; $n++) {
            Institution::create(['name' => 'Master Sintetis '.str_pad((string) $n, 2, '0', STR_PAD_LEFT)]);
        }
        $endpoint = '/admin/master-instansi/pilihan';
        $this->getJson($endpoint)->assertUnauthorized();
        $this->actingAs($this->admin());
        $first = $this->getJson($endpoint.'?q=Master')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(20, 'options')->assertJsonPath('has_more', true)->json('options');
        $second = $this->getJson($endpoint.'?q=Master&page=2')->assertOk()->assertJsonCount(5, 'options')->assertJsonPath('has_more', false)->json('options');
        $this->assertEmpty(array_intersect(array_column($first, 'id'), array_column($second, 'id')));
        $this->getJson($endpoint.'?q=Riwayat')->assertOk()->assertExactJson(['options' => [['id' => (string) $i->id, 'name' => $i->name, 'active' => false]], 'has_more' => false]);
        $this->getJson($endpoint.'?q=Tidak terpakai')->assertOk()->assertJsonCount(0, 'options');
        $this->getJson($endpoint.'?q=Umum%2FPerorangan')->assertOk()->assertJsonPath('options.0.id', 'public');
        Institution::create(['name' => 'Instansi 100% Sintetis']);
        $this->getJson($endpoint.'?q=%25')->assertOk()->assertJsonCount(1, 'options');
        $this->getJson($endpoint.'?page=0')->assertUnprocessable();
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->getJson($endpoint)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))->getJson($endpoint)->assertForbidden();
    }

    public function test_fixed_public_institution_filters_participants_without_a_master_foreign_key(): void
    {
        [$i, $batch, $public] = $this->fixture();
        $s = app(Registration::class);
        $ticket = $this->issue($s, $s->reserve($this->input($i, $public), 'public')->id, 'public', $this->answers());
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $s->submit($s->reserve($this->input($i, $allocations[0], 2), 'invited', $grant)->id, 'invited', $this->answers());
        $this->assertNull($ticket->institution_id);
        $this->actingAs($this->admin())->get('/admin/peserta?institution=public')->assertInertia(fn (Assert $p) => $p
            ->where('tickets.total', 1)->where('tickets.data.0.id', $ticket->id)->where('selected_institution.id', 'public')->where('selected_institution.name', 'Umum/Perorangan'));
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor?institution=public')->assertOk()->streamedContent());
        $this->assertSame(6, $book->getActiveSheet()->getHighestDataRow());
        $this->assertSame('Umum/Perorangan', $book->getActiveSheet()->getCell('P6')->getValue());
        $book->disconnectWorksheets();
        $this->get('/admin/peserta?institution=public&lane=internal')->assertInertia(fn (Assert $p) => $p->where('tickets.total', 0));
    }

    public function test_partial_filter_updates_only_resolve_table_and_selected_institution_and_match_export(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $a = $allocations[0];
        $s = app(Registration::class);
        $first = $s->submit($s->reserve($this->input($i, $a), 'one', $grant)->id, 'one', $this->answers());
        $s->submit($s->reserve($this->input($i, $a, 2), 'two', $grant)->id, 'two', $this->answers());
        $s->approve($first->id, $this->reviewer());
        $i->update(['name' => 'Nama Master Berubah', 'active' => false]);
        $query = 'institution='.$i->id.'&validation=valid&role=companion&gender=Perempuan';
        $this->actingAs($this->admin());
        $sql = [];
        DB::listen(function ($event) use (&$sql) {
            $sql[] = $event->sql;
        });
        $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/admin/peserta')), 'X-Inertia-Partial-Component' => 'Participants', 'X-Inertia-Partial-Data' => 'tickets,filters,selected_institution'])->get('/admin/peserta?'.$query);
        $response->assertOk()->assertJsonPath('props.tickets.total', 1)->assertJsonPath('props.tickets.data.0.validation_status', 'Valid')
            ->assertJsonPath('props.selected_institution.name', 'Nama Master Berubah')->assertJsonPath('props.selected_institution.active', false)
            ->assertJsonMissingPath('props.filters.gender')->assertJsonMissingPath('props.filters.role')
            ->assertJsonMissingPath('props.batches')->assertJsonMissingPath('props.activities')->assertJsonMissingPath('props.institutions')
            ->assertJsonMissingPath('props.allocations')->assertJsonMissingPath('props.jersey_sizes')->assertJsonMissingPath('props.status_options');
        $this->assertFalse(collect($sql)->contains(fn ($q) => str_contains($q, 'from "batches"') || str_contains($q, 'from "activities"')));
        $this->flushHeaders();
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor?'.$query)->assertOk()->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame('Valid', $sheet->getCell('V6')->getValue());
        $this->assertSame($response->json('props.tickets.data.0.name'), $sheet->getCell('C6')->getValue());
        $this->assertSame(6, $sheet->getHighestDataRow());
        $book->disconnectWorksheets();
        $this->get('/admin/peserta?'.$query)->assertInertia(fn (Assert $p) => $p
            ->where('tickets.total', 1)->has('tickets.data.0', 12)->where('tickets.data.0.can_collect_race_pack', true)
            ->missing('allocations')->missing('participant_types')->missing('jersey_sizes')->missing('institutions'));
    }

    public function test_cancellation_filter_excludes_cancelled_tickets_from_both_table_and_excel(): void
    {
        [$i, , $allocation] = $this->fixture();
        $s = app(Registration::class);
        foreach ([1, 2, 3] as $number) {
            $hold = $s->reserve($this->input($i, $allocation, $number), 'owner-'.$number);
            $submission = $s->submit($hold->id, 'owner-'.$number, $this->answers());
            if ($number < 3) {
                $ticket = $s->approve($submission->id, $this->reviewer());
                if ($number === 2) {
                    $ticket->update(['status' => 'cancelled']);
                }
            }
        }
        $this->actingAs($this->admin());
        foreach (['not_cancelled' => 2, 'cancelled' => 1] as $state => $count) {
            $query = '?cancellation='.$state;
            $this->get('/admin/peserta'.$query)->assertInertia(fn (Assert $p) => $p->where('tickets.total', $count)->where('filters.cancellation', $state));
            $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor'.$query)->assertOk()->streamedContent());
            $sheet = $book->getActiveSheet();
            $this->assertSame(1, $book->getSheetCount());
            $this->assertSame(5 + $count, $sheet->getHighestDataRow());
            for ($row = 6; $row <= 5 + $count; $row++) {
                $this->assertSame($state === 'cancelled', $sheet->getCell('X'.$row)->getValue() === 'Tidak berlaku');
            }
            $book->disconnectWorksheets();
        }
        $this->get('/admin/peserta?validation=valid&cancellation=not_cancelled')->assertInertia(fn (Assert $p) => $p->where('tickets.total', 1));
        $this->getJson('/admin/peserta?cancellation=unknown')->assertUnprocessable();
        $this->getJson('/admin/peserta-ekspor?cancellation=unknown')->assertUnprocessable();
    }
}
