<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\EventSetting;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class CategoryNamesTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    public function test_new_names_appear_in_options_ticket_scanner_dashboard_and_excel_without_changing_identity(): void
    {
        [$i, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($i, $allocation), 'owner')->id, 'owner', $this->answers());
        $this->assertSame('Fun Run 5K', Activity::findOrFail(1)->name);
        $this->assertSame('Inclusive Walk 2K', Activity::findOrFail(2)->name);
        $this->assertSame('INTEGRITY PARADE', Activity::findOrFail(3)->name);
        $this->assertSame('Fun Run 5K', $service->options()[0]['activity']);
        $this->assertSame('Fun Run 5K', app(Operations::class)->poster($ticket)['activity']);
        $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $p) => $p->where('ticket.activity', 'Fun Run 5K')->where('ticket.bib', $ticket->displayBib()));
        $this->actingAs($this->admin())->get('/petugas/race-pack/dashboard')->assertInertia(fn (Assert $p) => $p->where('participants.data.0.activity', 'Fun Run 5K'));
        $this->get('/admin/peserta')->assertInertia(fn (Assert $p) => $p->where('tickets.data.0.activity', 'Fun Run 5K'));
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor')->assertOk()->streamedContent());
        $this->assertSame('Fun Run 5K', $book->getActiveSheet()->getCell('O6')->getValue());
        $book->disconnectWorksheets();
    }

    public function test_rename_migration_is_idempotent_and_preserves_operational_rows_and_custom_faq_content(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        DB::table('activities')->where('id', 1)->update(['name' => 'BEDAS RUN 5K']);
        DB::table('activities')->where('id', 2)->update(['name' => 'INCLUSIVE RUN 2K']);
        EventSetting::findOrFail(1)->update(['faqs' => [['question' => 'BEDAS RUN 5K dan INCLUSIVE RUN 2K?', 'answer' => 'Konten panitia: HAKORDIA BEDAS RUN 5K dan INCLUSIVE RUN 2K.']], 'announcement' => 'Info BEDAS RUN 5K', 'race_pack_info' => 'Race pack INCLUSIVE RUN 2K']);
        $before = [];
        foreach (['allocations', 'reservations', 'submissions', 'tickets', 'identities', 'bib_numbers'] as $table) {
            $before[$table] = DB::table($table)->orderBy($table === 'bib_numbers' ? 'bib' : 'id')->get()->toJson();
        }
        $migration = require database_path('migrations/2026_11_09_000020_rename_run_categories.php');
        $migration->up();
        $migration->up();
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy($table === 'bib_numbers' ? 'bib' : 'id')->get()->toJson(), $table);
        }
        $settings = EventSetting::findOrFail(1);
        $this->assertSame('Fun Run 5K dan Inclusive Walk 2K?', $settings->faqs[0]['question']);
        $this->assertSame('Konten panitia: Fun Run 5K dan Inclusive Walk 2K.', $settings->faqs[0]['answer']);
        $this->assertSame('Info Fun Run 5K', $settings->announcement);
        $this->assertSame('Race pack Inclusive Walk 2K', $settings->race_pack_info);
        $this->assertSame('Fun Run 5K', app(Operations::class)->poster($ticket->fresh())['activity']);
    }
}
