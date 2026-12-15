<?php

namespace Tests\Feature;

use App\Models\Booth;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class ParticipantReportTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    private function exportRows(string $query = ''): array
    {
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor'.$query)->assertOk()->streamedContent());
        $this->assertSame(1, $book->getSheetCount());
        $sheet = $book->getActiveSheet();
        $headers = $sheet->rangeToArray('A5:AD5')[0];
        $last = $sheet->getHighestDataRow();
        $rows = [];
        for ($row = 6; $row <= $last; $row++) {
            $rows[] = array_combine($headers, $sheet->rangeToArray('A'.$row.':'.$sheet->getHighestDataColumn().$row, null, false, false)[0]);
        }
        $book->disconnectWorksheets();

        return $rows;
    }

    public function test_pending_rejected_valid_and_legacy_are_included_once_without_unsubmitted_holds_or_private_payloads(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $first = $this->issue($service, $service->reserve($this->input($i, $a), 'valid')->id, 'valid', $this->answers());
        $pending = $service->submit($service->reserve($this->input($i, $a, 2), 'pending')->id, 'pending', [...$this->answers(), 'name' => 'Menunggu Sintetis', 'gender' => 'Perempuan', 'jersey_size' => 'L']);
        $rejected = $service->submit($service->reserve($this->input($i, $a, 3), 'rejected')->id, 'rejected', [...$this->answers(), 'name' => 'Ditolak Sintetis']);
        $service->reject($rejected->id, $this->reviewer(), 'Alasan penolakan sintetis');
        $legacy = $this->issue($service, $service->reserve($this->input($i, $a, 4), 'legacy')->id, 'legacy', [...$this->answers(), 'name' => 'Tiket Lama Sintetis']);
        DB::table('submissions')->where('reservation_id', $legacy->reservation_id)->delete();
        $service->reserve($this->input($i, $a, 5), 'unsubmitted');
        $this->actingAs($this->admin())->get('/admin/peserta')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 4)
            ->where('tickets.total', 4)->missing('tickets.data.0.answers_cipher')->missing('tickets.data.0.private_data')->where('tickets.data.0.nik', $this->input($i, $a)['nik'])->missing('tickets.data.0.whatsapp')->missing('tickets.data.0.blood_type'));
        $this->get('/admin/peserta?q=&lane=&batch=')->assertInertia(fn (Assert $p) => $p->where('filters', [])->where('tickets.total', 4));
        $this->get('/admin/peserta?validation=pending&gender=Perempuan&jersey_size=L&q=F5')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 1)
            ->where('tickets.data.0.id', $pending->id)->where('tickets.data.0.bib', 'F5 520002')->missing('tickets.data.0.bib_state')->where('tickets.data.0.pickup_status', 'Belum ada tiket'));
        $this->getJson('/admin/peserta/'.$pending->id)->assertOk()->assertJsonPath('answers.nik', $this->input($i, $a, 2)['nik'])->assertJsonPath('validation_status', 'Menunggu');
        $rows = $this->exportRows();
        $this->assertCount(4, $rows);
        $this->assertEqualsCanonicalizing(['Valid', 'Menunggu', 'Ditolak', 'Tiket lama'], array_column($rows, 'Status Validasi'));
        $this->assertSame('Alasan penolakan sintetis', collect($rows)->firstWhere('Nama Lengkap Peserta', 'Ditolak Sintetis')['Alasan Penolakan']);
        $this->assertDatabaseHas('audits', ['action' => 'participant.viewed', 'subject' => $pending->id]);
        $json = json_encode($rows);
        foreach ([$first->access_token, $first->qr_token] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $service->approve($pending->id, $this->reviewer());
        $this->getJson('/admin/peserta/'.$pending->id)->assertOk()->assertJsonPath('validation_status', 'Valid');
    }

    public function test_pickup_corrections_and_multiple_booth_entries_never_duplicate_participants(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $admin = $this->admin();
        $this->actingAs($admin);
        $ops = app(Operations::class);
        $booth = Booth::create(['name' => 'Booth Sintetis', 'display_token' => str_repeat('b', 64), 'display_hash' => hash('sha256', str_repeat('b', 64))]);
        $ops->collect($ticket->qr_token, $admin->id);
        $ops->enqueue($booth->id, $ticket->qr_token, (string) Str::uuid());
        $ops->control($booth->id, 'next', null, $admin->id);
        $ops->control($booth->id, 'reset', null, $admin->id);
        $ops->enqueue($booth->id, $ticket->qr_token, (string) Str::uuid());
        $rows = $this->exportRows('?pickup=collected&booth=queued');
        $this->assertCount(1, $rows);
        $this->assertSame('Sudah diambil', $rows[0]['Status Race Pack']);
        $this->assertSame('Diambil sendiri', $rows[0]['Metode Pengambilan']);
        $this->assertArrayNotHasKey('Nama booth', $rows[0]);
        $ops->correct($ticket->id, $admin->id, 'Koreksi sintetis untuk pengujian');
        $this->assertCount(0, $this->exportRows('?pickup=collected'));
        $rows = $this->exportRows('?pickup=not_collected');
        $this->assertCount(1, $rows);
        $this->assertDatabaseHas('audits', ['action' => 'race_pack.corrected', 'reason' => 'Koreksi sintetis untuk pengujian']);
        $this->assertSame('Diambil sendiri', $rows[0]['Metode Pengambilan']);
        $ops->collect($ticket->qr_token, $admin->id);
        $this->assertCount(1, $this->exportRows('?pickup=collected'));
        $this->assertSame(1, DB::table('pickups')->count());
    }

    public function test_full_export_adds_private_text_in_same_sheet_but_excludes_medical_history_and_access_tokens(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($i, $a), 'owner')->id, 'owner', [...$this->answers(), 'medical_history' => 'Riwayat sangat terbatas sintetis']);
        $this->actingAs($this->admin());
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor?include_private=1')->assertOk()->streamedContent());
        $this->assertSame(1, $book->getSheetCount());
        $sheet = $book->getActiveSheet();
        $headers = $sheet->rangeToArray('A5:AD5')[0];
        foreach (['NIK' => $this->input($i, $a)['nik'], 'Nomor Whatsapp' => '081234567890', 'Kontak Darurat' => '081234567891', 'Detail Alamat' => $this->answers()['address'], 'Golongan Darah' => 'Tidak tahu'] as $label => $value) {
            $cell = $sheet->getCell(Coordinate::stringFromColumnIndex(array_search($label, $headers) + 1).'6');
            $this->assertSame($value, $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        }
        $content = json_encode($sheet->toArray());
        foreach (['Riwayat sangat terbatas sintetis', $ticket->access_token, $ticket->qr_token, 'nik_hmac', 'answers_cipher'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }
        $this->assertNull($sheet->getFreezePane());
        $this->assertDatabaseHas('audits', ['action' => 'participants.exported', 'subject' => 'xlsx:lengkap']);
        $this->getJson('/admin/peserta/'.$ticket->id)->assertOk()->assertJsonPath('answers.medical_history', 'Riwayat sangat terbatas sintetis');
        $book->disconnectWorksheets();
    }

    public function test_companions_have_independent_rows_and_linked_names_bibs_with_disabled_data_only_in_detail(): void
    {
        [$i, $batch] = $this->fixture();
        [, , $grant, $allocations] = $this->invitationFixture($batch, $i);
        $service = app(Registration::class);
        $input = [...$this->input($i, $allocations[1]), ...$this->answers(), 'is_disabled' => true, 'has_companion' => true,
            'companion' => [...$this->answers(), 'name' => 'Pendamping Sintetis', 'gender' => 'Perempuan', 'nik' => str_pad('2', 16, '0', STR_PAD_LEFT), 'whatsapp' => '081234567890']];
        $submission = $service->submitInvitation($input, 'owner', $grant);
        $service->approve($submission->id, $this->reviewer());
        $this->actingAs($this->admin());
        $rows = $this->exportRows('?lane=internal&activity=2');
        $this->assertCount(2, $rows);
        $this->assertSame('Peserta utama', $rows[0]['Peran Peserta']);
        $this->assertSame('Pendamping Sintetis', $rows[0]['Nama Pasangan Peserta/Pendamping']);
        $this->assertSame('F2 70002', $rows[0]['BIB Pasangan']);
        $this->assertSame('M2 70001', $rows[1]['BIB Pasangan']);
        $this->assertCount(1, $this->exportRows('?q=Pendamping%20Sintetis'));
        $i->update(['name' => 'Nama Master Baru Sintetis']);
        $this->assertCount(2, $this->exportRows('?institution='.$i->id));
        $main = Ticket::where('reservation_id', $submission->reservation_id)->sole();
        $this->getJson('/admin/peserta/'.$main->id)->assertOk()->assertJsonPath('answers.is_disabled', true)->assertJsonPath('answers.has_companion', true);
        $this->get('/admin/peserta')->assertInertia(fn (Assert $p) => $p->has('tickets.data', 2)->missing('tickets.data.0.is_disabled')->missing('tickets.data.0.medical_history'));
    }

    public function test_removed_filters_are_ignored_and_invalid_current_filters_or_roles_cannot_access_private_data(): void
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);
        $ticket = $this->issue($service, $service->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $this->actingAs($this->admin());
        $this->get('/admin/peserta?role=companion&institution_name=TidakAda&gender=unknown&submitted_to=bad')->assertInertia(fn (Assert $p) => $p->where('filters', [])->where('tickets.total', 1));
        $this->assertCount(1, $this->exportRows('?role=companion&institution_name=TidakAda'));
        foreach (['validation=unknown', 'institution=999999999', 'lane=unknown', 'pickup=unknown'] as $query) {
            $this->getJson('/admin/peserta-ekspor?'.$query)->assertUnprocessable();
        }
        $this->getJson('/admin/peserta/not-a-uuid')->assertNotFound();
        $this->getJson('/admin/peserta/'.Str::uuid())->assertNotFound();
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]));
            $this->get('/admin/peserta')->assertForbidden();
            $this->get('/admin/peserta-ekspor')->assertForbidden();
            $this->getJson('/admin/peserta/'.$ticket->id)->assertForbidden();
        }
    }
}
