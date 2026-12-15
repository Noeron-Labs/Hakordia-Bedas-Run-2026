<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\Pickup;
use App\Models\User;
use App\Services\Operations;
use App\Services\ParticipantReport;
use App\Services\Registration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class PickupRepresentativeTest extends TestCase
{
    use DatabaseMigrations, EventFixture, ReadsSpreadsheet;

    private function participant()
    {
        [$i, , $a] = $this->fixture();
        $service = app(Registration::class);

        return $this->issue($service, $service->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
    }

    private function representative(): array
    {
        return ['collection_method' => 'representative', 'representative_name' => 'Wakil Sintetis', 'representative_whatsapp' => '089876543210', 'representative_note' => '=Catatan sintetis'];
    }

    public function test_validation_requires_only_name_and_phone_for_representatives_and_scan_has_no_side_effect(): void
    {
        $ticket = $this->participant();
        $this->actingAs(User::factory()->create(['role' => 'race_pack', 'active' => true]));
        $this->postJson('/petugas/race-pack/scan', ['token' => $ticket->qr_token])->assertOk()->assertJsonPath('pickup', null);
        $base = ['token' => $ticket->qr_token, 'confirmed' => true];
        foreach ([
            [['collection_method' => 'representative'], ['representative_name', 'representative_whatsapp']],
            [[...$this->representative(), 'representative_name' => '   ', 'representative_whatsapp' => 'abc'], ['representative_name', 'representative_whatsapp']],
            [[...$this->representative(), 'representative_name' => str_repeat('a', 151), 'representative_note' => str_repeat('b', 1001)], ['representative_name', 'representative_note']],
            [[...$this->representative(), 'representative_whatsapp' => ['08123']], ['representative_whatsapp']],
            [['collection_method' => 'unknown'], ['collection_method']],
        ] as [$input, $errors]) {
            $this->postJson('/petugas/race-pack/konfirmasi', [...$base, ...$input])->assertUnprocessable()->assertJsonValidationErrors($errors);
        }
        $this->postJson('/petugas/race-pack/konfirmasi', [...$base, ...$this->representative(), 'confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseCount('pickups', 0);
        $this->assertSame(0, Audit::where('action', 'race_pack.collected')->count());
        $this->postJson('/petugas/race-pack/konfirmasi', [...$base, ...$this->representative(), 'representative_note' => null])->assertOk()->assertJsonPath('pickup.note', null);
    }

    public function test_receiver_is_encrypted_and_repeated_confirmation_preserves_first_receiver(): void
    {
        $ticket = $this->participant();
        $staff = User::factory()->create(['name' => 'Petugas Sintetis', 'role' => 'race_pack', 'active' => true]);
        $input = [...$this->representative(), 'representative_name' => '  Wakil   Sintetis  ', 'representative_whatsapp' => '0898-7654 3210'];
        $this->actingAs($staff)->postJson('/petugas/race-pack/konfirmasi', ['token' => $ticket->qr_token, 'confirmed' => true, ...$input])->assertOk()
            ->assertJsonPath('pickup.method', 'representative')->assertJsonPath('pickup.receiver_name', 'Wakil Sintetis')
            ->assertJsonPath('pickup.representative_whatsapp', '089876543210')->assertJsonPath('pickup.staff', $staff->name);
        $this->postJson('/petugas/race-pack/konfirmasi', ['token' => $ticket->qr_token, 'confirmed' => true, 'collection_method' => 'self'])->assertOk()->assertJsonPath('pickup.receiver_name', 'Wakil Sintetis');
        $this->postJson('/petugas/race-pack/scan', ['token' => $ticket->qr_token])->assertOk()->assertJsonPath('pickup.note', '=Catatan sintetis');
        $pickup = Pickup::sole();
        $audit = Audit::where('action', 'race_pack.collected')->sole();
        foreach (['Wakil Sintetis', '089876543210', '=Catatan sintetis'] as $secret) {
            $this->assertStringNotContainsString($secret, $pickup->getRawOriginal('representative_data'));
            $this->assertStringNotContainsString($secret, $audit->getRawOriginal('private_data'));
            $this->assertStringNotContainsString($secret, $pickup->toJson());
            $this->assertStringNotContainsString($secret, $audit->toJson());
        }
        $this->assertStringNotContainsString('=Catatan sintetis', $pickup->getRawOriginal('staff_note'));
        $this->assertSame('Wakil Sintetis', $audit->private_data['receiver_name']);
        $this->assertDatabaseCount('pickups', 1);
        $this->assertSame(1, Audit::where('action', 'race_pack.collected')->count());
        $this->getJson('/admin/peserta/'.$ticket->id)->assertForbidden();
        $this->postJson('/admin/race-pack/'.$ticket->id.'/koreksi', ['reason' => 'Koreksi sintetis'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'booth', 'active' => true]))->postJson('/petugas/race-pack/scan', ['token' => $ticket->qr_token])->assertForbidden();
        $this->getJson('/tiket/'.$ticket->access_token)->assertDontSee('089876543210')->assertDontSee('Wakil Sintetis');
    }

    public function test_correction_keeps_encrypted_history_and_self_collection_clears_previous_receiver(): void
    {
        $ticket = $this->participant();
        $admin = $this->admin();
        $ops = app(Operations::class);
        $ops->collect($ticket->qr_token, $admin->id, $this->representative());
        $ops->correct($ticket->id, $admin->id, 'Koreksi penerima sintetis');
        $this->assertNull($ops->preview($ticket)['pickup']);
        $audit = Audit::where('action', 'race_pack.corrected')->sole();
        $this->assertSame('Wakil Sintetis', $audit->private_data['receiver']['receiver_name']);
        $this->assertSame($admin->id, $audit->private_data['staff_id']);
        $result = $ops->collect($ticket->qr_token, $admin->id, [...$this->representative(), 'collection_method' => 'self']);
        $this->assertSame($ticket->name, $result['pickup']['receiver_name']);
        $this->assertSame('Diambil sendiri', $result['pickup']['method_label']);
        $this->assertNull(Pickup::sole()->getRawOriginal('representative_data'));
        $this->assertNull($result['pickup']['representative_whatsapp']);
        $this->assertDatabaseCount('pickups', 1);
        $this->assertSame(2, Audit::where('action', 'race_pack.collected')->count());
        $this->assertSame('089876543210', $audit->fresh()->private_data['receiver']['representative_whatsapp']);
    }

    public function test_self_collection_accepts_optional_note_and_preserves_it_in_reports_and_audit(): void
    {
        $ticket = $this->participant();
        $admin = $this->admin();
        $base = ['token' => $ticket->qr_token, 'confirmed' => true, 'collection_method' => 'self'];
        $this->actingAs($admin);
        foreach ([str_repeat('a', 1001), ['bukan teks']] as $invalid) {
            $this->postJson('/petugas/race-pack/konfirmasi', [...$base, 'representative_note' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('representative_note');
        }
        $this->assertDatabaseCount('pickups', 0);
        $this->postJson('/petugas/race-pack/konfirmasi', [...$base, 'representative_note' => '  =Catatan peserta sendiri  '])->assertOk()
            ->assertJsonPath('pickup.note', '=Catatan peserta sendiri')->assertJsonPath('pickup.receiver_name', $ticket->name);
        $pickup = Pickup::sole();
        $this->assertNull($pickup->representative_data);
        $this->assertStringNotContainsString('Catatan peserta sendiri', $pickup->getRawOriginal('staff_note'));
        $this->assertStringNotContainsString('Catatan peserta sendiri', $pickup->toJson());
        $this->assertSame('=Catatan peserta sendiri', Audit::where('action', 'race_pack.collected')->sole()->private_data['note']);
        $report = app(ParticipantReport::class);
        $this->assertSame('=Catatan peserta sendiri', $report->row($report->query()->first())['pickup_note']);
        $this->getJson('/admin/peserta/'.$ticket->id)->assertOk()->assertJsonPath('pickup_note', '=Catatan peserta sendiri');
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor')->assertOk()->streamedContent());
        $sheet = $book->getActiveSheet();
        $headers = $sheet->rangeToArray('A5:AD5')[0];
        $row = array_combine($headers, $sheet->rangeToArray('A6:AD6', null, false, false)[0]);
        $this->assertSame('=Catatan peserta sendiri', $row['Catatan Petugas']);
        $book->disconnectWorksheets();
        $this->postJson('/petugas/race-pack/konfirmasi', [...$base, 'representative_note' => 'Tidak boleh menimpa'])->assertOk()->assertJsonPath('pickup.note', '=Catatan peserta sendiri');
        app(Operations::class)->correct($ticket->id, $admin->id, 'Koreksi sintetis');
        $this->assertSame('=Catatan peserta sendiri', Audit::where('action', 'race_pack.corrected')->sole()->private_data['receiver']['note']);
        $this->postJson('/petugas/race-pack/konfirmasi', $base)->assertOk()->assertJsonPath('pickup.note', null);
        $this->assertNull(Pickup::sole()->staff_note);
    }

    public function test_previous_encrypted_representative_notes_remain_readable(): void
    {
        $ticket = $this->participant();
        Pickup::create(['ticket_id' => $ticket->id, 'user_id' => $this->admin()->id, 'collected_at' => Registration::time(), 'collection_method' => 'representative', 'representative_data' => ['name' => 'Wakil lama', 'whatsapp' => '089876543210', 'note' => 'Catatan lama sintetis']]);
        $this->assertSame('Catatan lama sintetis', app(Operations::class)->preview($ticket)['pickup']['note']);
        $report = app(ParticipantReport::class);
        $this->assertSame('Catatan lama sintetis', $report->row($report->query()->first())['pickup_note']);
    }

    public function test_legacy_pickup_is_not_assumed_to_be_self_and_constraint_rejects_inconsistent_receiver(): void
    {
        $ticket = $this->participant();
        $admin = $this->admin();
        $pickup = Pickup::create(['ticket_id' => $ticket->id, 'user_id' => $admin->id, 'collected_at' => Registration::time()]);
        $result = app(Operations::class)->collect($ticket->qr_token, $admin->id, $this->representative());
        $this->assertSame('Metode belum tercatat', $result['pickup']['method_label']);
        $this->assertNull($result['pickup']['receiver_name']);
        $report = app(ParticipantReport::class);
        $row = $report->row($report->query()->first());
        $this->assertSame('Metode belum tercatat', $row['pickup_method']);
        $this->assertNull($pickup->fresh()->collection_method);
        $this->expectException(QueryException::class);
        DB::table('pickups')->where('id', $pickup->id)->update(['representative_data' => 'inconsistent']);
    }

    public function test_report_list_hides_representative_contact_and_template_export_includes_it_for_admin(): void
    {
        $ticket = $this->participant();
        $admin = $this->admin();
        app(Operations::class)->collect($ticket->qr_token, $admin->id, $this->representative());
        $this->actingAs($admin)->get('/admin/peserta')->assertInertia(fn (Assert $p) => $p
            ->missing('tickets.data.0.pickup_method')->missing('tickets.data.0.pickup_receiver_name')
            ->missing('tickets.data.0.pickup_representative_whatsapp')->missing('tickets.data.0.pickup_representative_cipher'));
        $this->getJson('/admin/peserta/'.$ticket->id)->assertOk()->assertJsonPath('answers.pickup_representative_whatsapp', '089876543210');
        foreach ([false, true] as $private) {
            $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor?include_private='.(int) $private)->assertOk()->streamedContent());
            $this->assertSame(1, $book->getSheetCount());
            $sheet = $book->getActiveSheet();
            $this->assertSame('Sheet1', $sheet->getTitle());
            $headers = $sheet->rangeToArray('A5:AD5')[0];
            $values = $sheet->rangeToArray('A6:AD6', null, false, false)[0];
            $row = array_combine($headers, $values);
            $this->assertSame(30, count($headers));
            $this->assertSame('Diwakilkan', $row['Metode Pengambilan']);
            $this->assertSame('Wakil Sintetis', $row['Nama Wakil']);
            $this->assertSame('=Catatan sintetis', $row['Catatan Petugas']);
            foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
                $this->assertNotSame(DataType::TYPE_FORMULA, $sheet->getCell($coordinate)->getDataType());
            }
            $this->assertSame('089876543210', $row['Nomor WA Wakil']);
            $book->disconnectWorksheets();
        }
    }
}
