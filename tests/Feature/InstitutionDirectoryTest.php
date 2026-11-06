<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Audit;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\User;
use App\Services\InstitutionImport;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class InstitutionDirectoryTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    private function excel(array $names, string $header = 'nama_instansi'): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setCellValue('A1', $header);
        foreach ($names as $index => $name) {
            $book->getActiveSheet()->setCellValue('A'.($index + 2), $name);
        }
        ob_start();
        (new Xlsx($book))->setPreCalculateFormulas(false)->save('php://output');
        $bytes = ob_get_clean();
        $book->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('instansi.xlsx', $bytes);
    }

    public function test_preview_reports_rows_and_invalid_file_cannot_write_any_institution(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin());
        Institution::create(['name' => 'Instansi Sudah Ada', 'active' => false]);
        $this->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Baru', ' dinas   baru ', 'instansi SUDAH ada', '', '=1+1', str_repeat('x', 151)])])->assertSessionHasNoErrors()->assertRedirect('/admin/master-instansi');
        $this->get('/admin/master-instansi')->assertInertia(fn (Assert $p) => $p->component('Institutions')->where('preview.counts.new', 1)->where('preview.counts.duplicate', 1)->where('preview.counts.existing', 1)->where('preview.counts.invalid', 2)->where('preview.counts.blank', 1)->where('preview.rows.3.row', 6));
        $this->post('/admin/master-instansi/impor', ['preview_id' => session('institution_preview')])->assertSessionHasErrors('file')->assertRedirect('/admin/master-instansi');
        $this->assertDatabaseCount('institutions', 1);
        $this->assertFalse(Institution::sole()->active);
        $this->assertSame(0, Audit::where('action', 'institutions.imported')->count());
    }

    public function test_import_is_idempotent_preserves_existing_status_and_is_bound_to_preview_owner_and_session(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->actingAs($admin);
        $existing = Institution::create(['name' => 'Dinas Lama', 'active' => false]);
        $this->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Baru', ' DINAS BARU ', 'Dinas Lama'])])->assertSessionHasNoErrors();
        $id = session('institution_preview');
        $this->assertDatabaseCount('institutions', 1);
        $this->post('/admin/master-instansi/impor', ['preview_id' => (string) Str::uuid()])->assertSessionHasErrors('file');
        $this->actingAs($this->admin())->post('/admin/master-instansi/impor', ['preview_id' => $id])->assertSessionHasErrors('file');
        $this->actingAs($admin)->post('/admin/master-instansi/impor', ['preview_id' => $id, 'rows' => [['name' => 'Disisipkan browser']]])->assertSessionHasNoErrors();
        $this->post('/admin/master-instansi/impor', ['preview_id' => $id])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('institutions', 2);
        $this->assertDatabaseHas('institutions', ['name' => 'Dinas Baru', 'prefix' => null, 'active' => true]);
        $this->assertFalse($existing->fresh()->active);
        $this->assertSame(1, Audit::where('action', 'institutions.imported')->count());
        $this->get('/admin/master-instansi')->assertInertia(fn (Assert $p) => $p->where('preview.result.inserted', 1)->where('preview.result.skipped', 2));
    }

    public function test_cancellation_discards_server_preview_and_stale_confirmation_cannot_import(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Batal Sintetis'])])->assertSessionHasNoErrors();
        $id = session('institution_preview');
        $cached = app(InstitutionImport::class)->read($id, $admin->id);
        $this->delete('/admin/master-instansi/pratinjau', ['preview_id' => $id])->assertSessionHasNoErrors()->assertSessionMissing('institution_preview')->assertRedirect('/admin/master-instansi')->assertSessionHas('message', 'Impor dibatalkan. Tidak ada instansi yang ditambahkan.');
        Storage::disk('local')->assertMissing('institution-imports/'.$id.'.json');
        $this->assertDatabaseCount('institutions', 0);
        $this->get('/admin/master-instansi')->assertInertia(fn (Assert $p) => $p->where('preview', null));
        $this->post('/admin/master-instansi/impor', ['preview_id' => $id])->assertSessionHasErrors('file');
        $this->delete('/admin/master-instansi/pratinjau', ['preview_id' => $id])->assertSessionHasNoErrors();
        $this->assertSame(1, Audit::where('action', 'institutions.import_cancelled')->count());
        $this->assertSame(0, Audit::where('action', 'institutions.imported')->count());
        try {
            app(InstitutionImport::class)->commit($cached, $admin->id);
            $this->fail('Salinan pratinjau sebelum pembatalan tidak boleh mengimpor.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }
        $this->assertDatabaseCount('institutions', 0);
    }

    public function test_cancellation_is_bound_to_owner_session_and_current_preview(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Pertama Sintetis'])]);
        $old = session('institution_preview');
        $this->delete('/admin/master-instansi/pratinjau', ['preview_id' => (string) Str::uuid()])->assertSessionHasErrors('file');
        $this->actingAs($this->admin())->delete('/admin/master-instansi/pratinjau', ['preview_id' => $old])->assertSessionHasErrors('file');
        Storage::disk('local')->assertExists('institution-imports/'.$old.'.json');
        $this->actingAs($admin)->withSession(['institution_preview' => null])->delete('/admin/master-instansi/pratinjau', ['preview_id' => $old])->assertSessionHasErrors('file');
        $this->withSession(['institution_preview' => $old])->delete('/admin/master-instansi/pratinjau', ['preview_id' => $old])->assertSessionHasNoErrors();
        $this->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Kedua Sintetis'])])->assertSessionHasNoErrors();
        $current = session('institution_preview');
        $this->delete('/admin/master-instansi/pratinjau', ['preview_id' => $old])->assertSessionHasNoErrors()->assertSessionHas('institution_preview', $current);
        Storage::disk('local')->assertExists('institution-imports/'.$current.'.json');
        $this->post('/admin/master-instansi/impor', ['preview_id' => $old])->assertSessionHasErrors('file');
        $this->post('/admin/master-instansi/impor', ['preview_id' => $current])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('institutions', ['name' => 'Dinas Kedua Sintetis']);
        $this->assertDatabaseMissing('institutions', ['name' => 'Dinas Pertama Sintetis']);
    }

    public function test_expired_preview_can_be_discarded_but_completed_import_cannot_be_undone(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin())->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Kedaluwarsa Sintetis'])]);
        $id = session('institution_preview');
        $this->travel(31)->minutes();
        $this->get('/admin/master-instansi')->assertInertia(fn (Assert $p) => $p->where('preview', null));
        $this->delete('/admin/master-instansi/pratinjau', ['preview_id' => $id])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing('institution-imports/'.$id.'.json');
        $this->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Dinas Tersimpan Sintetis'])]);
        $id = session('institution_preview');
        $this->post('/admin/master-instansi/impor', ['preview_id' => $id])->assertSessionHasNoErrors();
        $this->delete('/admin/master-instansi/pratinjau', ['preview_id' => $id])->assertSessionHasErrors('file');
        $this->assertDatabaseHas('institutions', ['name' => 'Dinas Tersimpan Sintetis']);
        $this->assertSame(1, Audit::where('action', 'institutions.imported')->count());
        Storage::disk('local')->assertExists('institution-imports/'.$id.'.json');
    }

    public function test_preview_paging_is_partial_and_does_not_reload_the_directory_query(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin())->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(array_map(fn ($n) => 'Instansi Sintetis '.$n, range(1, 61)))])->assertSessionHasNoErrors();
        DB::enableQueryLog();
        $response = $this->get('/admin/master-instansi?q=Sintetis&page=2&preview_page=2', ['X-Inertia' => 'true', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/admin/master-instansi')), 'X-Inertia-Partial-Component' => 'Institutions', 'X-Inertia-Partial-Data' => 'preview']);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $response->assertOk()->assertJsonPath('props.preview.page', 2)->assertJsonPath('props.preview.total', 61)->assertJsonCount(11, 'props.preview.rows')->assertJsonPath('props.preview.rows.0.row', 52)->assertJsonMissingPath('props.institutions');
        $this->assertFalse(collect($queries)->contains(fn ($query) => str_contains($query['query'], 'from "institutions"')));
        $this->assertDatabaseCount('institutions', 0);
    }

    public function test_bad_format_headers_limits_and_expired_preview_are_rejected(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin());
        foreach ([$this->excel(['Nama'], 'kolom_salah'), UploadedFile::fake()->createWithContent('instansi.xlsx', 'bukan zip'), $this->excel([])] as $file) {
            $this->post('/admin/master-instansi/pratinjau', ['file' => $file])->assertSessionHasErrors('file');
        }
        $book = new Spreadsheet;
        $book->getActiveSheet()->setCellValue('A1', 'nama_instansi')->setCellValue('A5002', 'Terlalu banyak');
        ob_start();
        (new Xlsx($book))->save('php://output');
        $bytes = ob_get_clean();
        $book->disconnectWorksheets();
        $this->post('/admin/master-instansi/pratinjau', ['file' => UploadedFile::fake()->createWithContent('instansi.xlsx', $bytes)])->assertSessionHasErrors('file');
        $this->post('/admin/master-instansi/pratinjau', ['file' => $this->excel(['Nama Sah'])])->assertSessionHasNoErrors();
        $id = session('institution_preview');
        $this->travel(31)->minutes();
        $this->post('/admin/master-instansi/impor', ['preview_id' => $id])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('institutions', 0);
    }

    public function test_template_and_all_mutations_require_active_admin(): void
    {
        $this->get('/admin/master-instansi')->assertRedirect('/masuk');
        $this->post('/admin/master-instansi', ['name' => 'Dinas'])->assertRedirect('/masuk');
        $this->delete('/admin/master-instansi/pratinjau')->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]));
            $this->get('/admin/master-instansi/template')->assertForbidden();
            $this->getJson('/instansi')->assertForbidden();
            $this->post('/admin/master-instansi/pratinjau', [])->assertForbidden();
            $this->post('/admin/master-instansi/impor', [])->assertForbidden();
            $this->delete('/admin/master-instansi/pratinjau', [])->assertForbidden();
            $this->put('/admin/master-instansi/1', [])->assertForbidden();
            $this->delete('/admin/master-instansi/1')->assertForbidden();
        }
        $admin = $this->admin();
        $response = $this->actingAs($admin)->get('/admin/master-instansi/template')->assertOk()->assertDownload('template-instansi.xlsx');
        $book = $this->readSpreadsheet($response->streamedContent());
        $this->assertSame('nama_instansi', $book->getActiveSheet()->getCell('A1')->getValue());
        $this->assertSame(1, $book->getActiveSheet()->getHighestDataRow());
        $book->disconnectWorksheets();
        $admin->update(['active' => false]);
        $this->actingAs($admin->fresh())->get('/admin/master-instansi')->assertForbidden();
        $this->delete('/admin/master-instansi/pratinjau', [])->assertForbidden();
    }

    public function test_directory_search_is_paged_and_only_shows_active_names_without_legacy_bib_fields(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant] = $this->invitationFixture($batch);
        for ($n = 1; $n <= 45; $n++) {
            Institution::create(['name' => 'Instansi Pencarian '.str_pad((string) $n, 2, '0', STR_PAD_LEFT)]);
        }
        Institution::create(['name' => 'Instansi Pencarian Nonaktif', 'active' => false]);
        $this->getJson('/instansi?q=Instansi')->assertForbidden();
        $this->withSession(['invitation_grant' => $grant])->getJson('/instansi?q=Pencarian')->assertOk()->assertJsonCount(20, 'options')->assertJsonPath('has_more', true)->assertJsonMissingPath('options.0.prefix')->assertJsonMissingPath('options.0.name_key');
        $this->getJson('/instansi?q=Pencarian&page=3')->assertJsonCount(5, 'options')->assertJsonPath('has_more', false);
        $this->getJson('/instansi?q=Pencarian%2004')->assertJsonPath('options.0.name', 'Instansi Pencarian 04')->assertJsonCount(1, 'options');
    }

    public function test_chosen_institution_is_authoritative_and_hold_keeps_snapshot_after_rename_or_deactivation(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch);
        $this->withSession(['invitation_grant' => $grant]);
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[0]), 'institution_id' => null, 'institution_name' => 'Nama bebas'])->assertSessionHasErrors('institution_id');
        $this->legacyInvitationHold([...$this->input($i, $allocations[0]), 'institution_name' => 'Nama palsu'])->assertSessionHasNoErrors();
        $hold = Reservation::sole();
        $this->assertSame($i->id, $hold->institution_id);
        $this->assertSame($i->name, $hold->institution_name);
        $this->actingAs($this->admin())->put('/admin/master-instansi/'.$i->id, ['name' => 'Nama Instansi Baru', 'active' => false])->assertSessionHasNoErrors();
        $this->delete('/admin/master-instansi/'.$i->id)->assertSessionHasErrors('registration');
        $this->assertSame($i->name, $hold->fresh()->institution_name);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $ticket = $this->approveSubmitted($hold->id);
        $this->assertSame($i->name, $ticket->institution_name);
        $this->assertSame('M5 530001', $ticket->displayBib());
        $this->post('/reservasi-undangan', [...$this->answers(), ...$this->input($i, $allocations[0], 2)])->assertSessionHasErrors('institution_id');
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_admin_targets_and_drafts_use_master_and_legacy_fixed_text_still_works(): void
    {
        [$i, $batch] = $this->fixture();
        [, , , $allocations] = $this->invitationFixture($batch);
        $this->actingAs($this->admin());
        $data = ['name' => 'Undangan Sintetis', 'batch_id' => $batch->id, 'institution_id' => $i->id, 'institution_name' => 'Diabaikan', 'max_uses' => 1, 'expires_at' => Registration::time()->addDay()->toIso8601String(), 'active' => true];
        $this->post('/admin/undangan', $data)->assertSessionHasNoErrors();
        $invitation = Invitation::where('name', 'Undangan Sintetis')->sole();
        $this->assertSame($i->name, $invitation->institution_name);
        $this->post('/admin/undangan-peserta', ['batch_id' => $batch->id, 'institution_id' => $i->id, 'name' => 'Nama Peserta Sintetis', 'number' => 1])->assertSessionHasNoErrors();
        $draft = Invitation::whereNotNull('draft_data')->sole();
        $this->assertSame($i->id, $draft->institution_id);
        $this->assertSame($i->name, $draft->draft_data['institution_name']);
        $legacy = $invitation->replicate();
        $legacy->name = 'Undangan teks lama';
        $legacy->institution_id = null;
        $legacy->institution_name = 'Instansi teks lama';
        $legacy->token_hash = hash('sha256', str_repeat('c', 64));
        $legacy->save();
        $hold = app(Registration::class)->reserve($this->input($i, $allocations[1], 3), 'legacy', ['id' => $legacy->id, 'token_hash' => $legacy->token_hash]);
        $this->assertSame('Instansi teks lama', $hold->institution_name);
        $this->assertNull($hold->institution_id);
    }

    public function test_normalized_duplicate_names_are_rejected_and_old_fields_survive_migration(): void
    {
        $this->actingAs($this->admin())->post('/admin/master-instansi', ['name' => ' Dinas   Pendidikan ', 'active' => true])->assertSessionHasNoErrors();
        $this->post('/admin/master-instansi', ['name' => 'dinas pendidikan', 'active' => true])->assertSessionHasErrors('name');
        $this->assertSame('Dinas Pendidikan', Institution::sole()->name);
        $this->delete('/admin/master-instansi/'.Institution::sole()->id)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('institutions', 0);
        $first = Institution::create(['name' => 'Instansi Lama', 'prefix' => '52', 'last_bib' => 12]);
        $migration = require database_path('migrations/2026_11_05_000012_create_institution_directory.php');
        $migration->down();
        DB::table('institutions')->insert(['name' => ' instansi   LAMA ', 'prefix' => '53', 'last_bib' => 8, 'active' => true]);
        $before = DB::table('institutions')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $migration->up();
        $after = DB::table('institutions')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('name_key')->all())->all();
        $this->assertSame($before, $after);
        $this->assertSame('instansi lama', $first->fresh()->name_key);
        $this->assertSame(1, Institution::whereNotNull('name_key')->count());
    }
}
