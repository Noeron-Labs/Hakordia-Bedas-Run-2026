<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\Institution;
use App\Models\ParticipantType;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class ParticipantExportTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    public function test_xlsx_is_readable_formatted_and_preserves_bib_and_literal_text_with_authorized_private_data(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $institution->update(['name' => str_repeat('Instansi Sintetis ', 8)]);
        $service = app(Registration::class);
        $first = $this->issue($service, $service->reserve($this->input($institution, $allocation), 'one')->id, 'one', [...$this->answers(), 'name' => '=HYPERLINK("https://example.test")', 'medical_history' => 'Riwayat sintetis terbatas', 'blood_type' => 'AB']);
        $second = $this->issue($service, $service->reserve($this->input($institution, $allocation, 2), 'two')->id, 'two', [...$this->answers(), 'name' => mb_substr(str_repeat('Nama Peserta Sintetis ', 7), 0, 150)]);
        $second->update(['status' => 'cancelled']);
        $response = $this->actingAs($this->admin())->get('/admin/peserta-ekspor')->assertOk()
            ->assertDownload('peserta-hakordia-2026.xlsx')->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $bytes = $response->streamedContent();
        $this->assertSame('PK', substr($bytes, 0, 2));
        $book = $this->readSpreadsheet($bytes);
        $sheet = $book->getActiveSheet();
        $this->assertSame('Sheet1', $sheet->getTitle());
        $this->assertSame(1, $book->getSheetCount());
        $this->assertSame(['No', 'NIK', 'Nama Lengkap Peserta'], $sheet->rangeToArray('A5:C5')[0]);
        $this->assertSame(['No', 'NIK', 'Nama Lengkap Peserta', 'Tanggal Lahir', 'Nomor Whatsapp', 'Kontak Darurat', 'Provinsi', 'Kota/Kabupaten', 'Kecamatan', 'Kelurahan/Desa', 'Detail Alamat', 'Nomor BIB', 'Jalur', 'Batch', 'Kategori', 'Instansi', 'Jenis Kelamin', 'Ukuran Jersey', 'Peran Peserta', 'Nama Pasangan Peserta/Pendamping', 'BIB Pasangan', 'Status Validasi', 'Alasan Penolakan', 'Status Tiket', 'Status Race Pack', 'Metode Pengambilan', 'Nama Wakil', 'Nomor WA Wakil', 'Catatan Petugas', 'Golongan Darah'], $sheet->rangeToArray('A5:AD5')[0]);
        $this->assertSame('AB', $sheet->getCell('AD6')->getValue());
        $this->assertSame('Tidak tahu', $sheet->getCell('AD7')->getValue());
        $this->assertSame('AD', $sheet->getHighestDataColumn());
        $this->assertSame('274E13', $sheet->getStyle('AD5')->getFill()->getStartColor()->getRGB());
        $this->assertSame('thin', $sheet->getStyle('AD6')->getBorders()->getBottom()->getBorderStyle());
        $this->assertSame('@', $sheet->getStyle('AD6')->getNumberFormat()->getFormatCode());
        $this->assertSame(1, $sheet->getCell('A6')->getValue());
        $this->assertSame($first->name, $sheet->getCell('C6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C6')->getDataType());
        $this->assertSame('M5 520001', $sheet->getCell('L6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('L6')->getDataType());
        $this->assertSame('@', $sheet->getStyle('L6')->getNumberFormat()->getFormatCode());
        $this->assertSame('Berlaku', $sheet->getCell('X6')->getValue());
        $this->assertSame('Tidak berlaku', $sheet->getCell('X7')->getValue());
        $this->assertTrue($sheet->getShowGridlines());
        $this->assertNull($sheet->getFreezePane());
        $this->assertSame('', $sheet->getAutoFilter()->getRange());
        $this->assertEquals(15.75, $sheet->getRowDimension(6)->getRowHeight());
        $this->assertEquals(21.44, $sheet->getColumnDimension('C')->getWidth());
        $this->assertSame(['A1:D1', 'A2:D2', 'A3:D3'], array_values($sheet->getMergeCells()));
        $this->assertSame('274E13', $sheet->getStyle('A5')->getFill()->getStartColor()->getRGB());
        $this->assertSame('thin', $sheet->getStyle('C6')->getBorders()->getBottom()->getBorderStyle());
        $this->assertSame('Aptos Narrow', $sheet->getStyle('C5')->getFont()->getName());
        $this->assertSame('Arial', $sheet->getStyle('B5')->getFont()->getName());
        $this->assertSame('Arial', $sheet->getStyle('C6')->getFont()->getName());
        $this->assertSame('landscape', $sheet->getPageSetup()->getOrientation());
        $this->assertSame($this->input($institution, $allocation)['nik'], $sheet->getCell('B6')->getValue());
        $this->assertSame('081234567890', $sheet->getCell('E6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B6')->getDataType());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('E6')->getDataType());
        $this->assertSame('dd/mm/yyyy', $sheet->getStyle('D6')->getNumberFormat()->getFormatCode());
        $this->assertIsNumeric($sheet->getCell('D6')->getValue());
        $this->assertStringContainsString('WIB · Jumlah peserta: 2', $sheet->getCell('A3')->getValue());
        $content = json_encode($sheet->toArray());
        foreach (['Riwayat sintetis terbatas', $first->qr_token, $first->access_token] as $private) {
            $this->assertStringNotContainsString($private, $content);
        }
        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            $this->assertNotSame(DataType::TYPE_FORMULA, $sheet->getCell($coordinate)->getDataType());
        }
        $this->assertDatabaseHas('audits', ['action' => 'participants.exported', 'subject' => 'xlsx:lengkap']);
        $book->disconnectWorksheets();
    }

    public function test_export_respects_all_filters_and_contains_every_matching_page(): void
    {
        [$institution, $batch, $allocation] = $this->fixture(40);
        $service = app(Registration::class);
        for ($number = 1; $number <= 32; $number++) {
            $this->issue($service, $service->reserve($this->input($institution, $allocation, $number), 'owner'.$number)->id, 'owner'.$number, [...$this->answers(), 'name' => 'Peserta Terpilih Sintetis '.$number]);
        }
        $other = Institution::create(['name' => 'Instansi Lain Sintetis', 'prefix' => '06']);
        [, , $grant, $invitations] = $this->invitationFixture($batch, $other);
        $this->issue($service, $service->reserve($this->input($other, $invitations[1], 33), 'excluded', $grant)->id, 'excluded', [...$this->answers(), 'name' => 'Peserta Lain Sintetis']);
        $type = ParticipantType::where('code', 'public')->firstOrFail();
        $query = http_build_query(['q' => 'Peserta Terpilih', 'institution' => 'public', 'batch' => $batch->id, 'activity' => 1, 'validation' => 'valid']);
        $book = $this->readSpreadsheet($this->actingAs($this->admin())->get('/admin/peserta-ekspor?'.$query)->assertOk()->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame('M5 520032', $sheet->getCell('L37')->getValue());
        $this->get('/admin/peserta?'.$query.'&page=2')->assertInertia(fn (AssertableInertia $p) => $p->where('tickets.from', 31)->where('tickets.current_page', 2)->has('tickets.data', 2)->where('tickets.data.0.bib', 'M5 520031'));
        $this->assertSame(37, $sheet->getHighestDataRow());
        $this->assertSame(32, $sheet->getCell('A37')->getValue());
        $this->assertStringContainsString('Jumlah peserta: 32', $sheet->getCell('A3')->getValue());
        $this->assertNull($sheet->getCell('A4')->getValue());
        $this->assertStringNotContainsString('Peserta Lain Sintetis', json_encode($sheet->toArray()));
        $book->disconnectWorksheets();
    }

    public function test_empty_export_has_headers_and_an_empty_state_without_fake_participants(): void
    {
        $book = $this->readSpreadsheet($this->actingAs($this->admin())->get('/admin/peserta-ekspor?q=TidakAda')->assertOk()->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame('No', $sheet->getCell('A5')->getValue());
        $this->assertNull($sheet->getCell('A6')->getValue());
        $this->assertSame('', $sheet->getAutoFilter()->getRange());
        $this->assertStringContainsString('Jumlah peserta: 0', $sheet->getCell('A3')->getValue());
        $book->disconnectWorksheets();
    }

    public function test_export_reads_pending_and_legacy_blood_types_without_changing_participant_data(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $service->submit($service->reserve($this->input($institution, $allocation), 'pending')->id, 'pending', [...$this->answers(), 'blood_type' => 'O']);
        $legacy = $this->issue($service, $service->reserve($this->input($institution, $allocation, 2), 'legacy')->id, 'legacy', $this->answers());
        $answers = $legacy->private_data;
        unset($answers['blood_type']);
        $legacy->update(['private_data' => $answers]);
        DB::table('submissions')->where('reservation_id', $legacy->reservation_id)->delete();
        $this->actingAs($this->admin());
        $tables = ['identities', 'reservations', 'submissions', 'tickets', 'allocations', 'bib_numbers'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy($table === 'bib_numbers' ? 'bib' : 'id')->get()->toArray();
        }
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor')->assertOk()->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame('O', $sheet->getCell('AD6')->getValue());
        $this->assertSame('-', $sheet->getCell('AD7')->getValue());
        foreach ($tables as $table) {
            $this->assertEquals($before[$table], DB::table($table)->orderBy($table === 'bib_numbers' ? 'bib' : 'id')->get()->toArray(), $table.' berubah setelah ekspor');
        }
        $book->disconnectWorksheets();
    }

    public function test_only_active_admins_can_export(): void
    {
        $this->get('/admin/peserta-ekspor')->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->get('/admin/peserta-ekspor')->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))->get('/admin/peserta-ekspor')->assertForbidden();
        $this->assertSame(0, Audit::where('action', 'participants.exported')->count());
    }
}
