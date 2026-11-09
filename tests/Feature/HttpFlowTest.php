<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\Batch;
use App\Models\Booth;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\Support\EventFixture;
use Tests\Support\ReadsSpreadsheet;
use Tests\TestCase;

class HttpFlowTest extends TestCase
{
    use DatabaseMigrations,EventFixture,ReadsSpreadsheet;

    public function test_web_flow_requires_consent_and_returns_same_ticket_on_retry(): void
    {
        [$i,$b,$a] = $this->fixture(1);
        $this->get('/daftar')->assertInertia(fn (Assert $p) => $p->component('Register')->where('reservation', null));
        $this->post('/reservasi', $this->input($i, $a))->assertRedirect('/daftar');
        $id = Reservation::firstOrFail()->id;
        $this->get('/daftar')->assertInertia(fn (Assert $p) => $p->where('reservation.id', $id)->where('reservation.nik', $this->input($i, $a)['nik']));
        $this->post('/reservasi/'.$id.'/konfirmasi', [...$this->answers(), 'consent' => false])->assertSessionHasErrors('consent');
        $this->assertSame(0, Ticket::count());
        $this->post('/reservasi/'.$id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $submission = Submission::sole();
        $this->assertDatabaseCount('tickets', 0);
        $this->post('/reservasi/'.$id.'/konfirmasi', $this->answers())->assertRedirect('/pendaftaran/'.$submission->id);
        $this->assertDatabaseCount('submissions', 1);
        $ticket = $this->approveSubmitted($id);
        $this->post('/reservasi/'.$id.'/konfirmasi', $this->answers())->assertRedirect('/tiket/'.$ticket->access_token);
        $this->assertSame(1, Ticket::count());
        $this->assertSame('520001', $ticket->bib);
        $this->get('/daftar')->assertInertia(fn (Assert $p) => $p->where('completed_ticket_url', '/tiket/'.$ticket->access_token));
    }

    public function test_registered_nik_returns_field_error_without_consuming_another_slot_or_bib(): void
    {
        [$institution, , $allocation] = $this->fixture(3);
        $input = $this->input($institution, $allocation);
        $service = app(Registration::class);
        $hold = $service->reserve($input, 'original-owner');
        $ticket = $this->issue($service, $hold->id, 'original-owner', $this->answers());
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->from('/')->post('/reservasi', $input)->assertRedirect('/daftar')
                ->assertSessionHasErrors(['nik' => 'NIK ini sudah terdaftar. Gunakan tautan tiket yang telah disimpan atau hubungi panitia.']);
        }
        $this->get('/daftar')->assertInertia(fn (Assert $page) => $page
            ->where('reservation', null)->where('completed_ticket_url', null));
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        $this->assertSame(2, $service->counts($allocation)['available']);
        $this->assertSame($ticket->qr_token, $ticket->fresh()->qr_token);
        $this->postJson('/reservasi', $input)->assertUnprocessable()
            ->assertJsonPath('errors.nik.0', 'NIK ini sudah terdaftar. Gunakan tautan tiket yang telah disimpan atau hubungi panitia.');
        $this->post('/reservasi', $this->input($institution, $allocation, 2))->assertSessionHasNoErrors()->assertRedirect('/daftar');
    }

    public function test_reservation_validation_returns_to_its_form_without_a_form_referer(): void
    {
        foreach (['/reservasi' => '/daftar', '/reservasi-undangan' => '/daftar-undangan'] as $endpoint => $form) {
            $this->get('/')->assertOk();
            $this->post($endpoint, [])->assertRedirect($form)->assertSessionHasErrors(['nik', 'allocation_id', 'whatsapp']);
            $this->from('/')->post($endpoint, [])->assertRedirect($form)->assertSessionHasErrors('nik');
        }
    }

    public function test_nik_held_in_another_session_returns_field_error_and_expired_hold_can_be_replaced(): void
    {
        [$institution, , $allocation] = $this->fixture(2);
        $input = $this->input($institution, $allocation);
        $hold = app(Registration::class)->reserve($input, 'other-owner');
        $this->from('/daftar')->post('/reservasi', $input)->assertRedirect('/daftar')
            ->assertSessionHasErrors(['nik' => 'NIK memiliki reservasi aktif pada sesi lain. Lanjutkan dari sesi tersebut atau tunggu kedaluwarsa.']);
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('bib_numbers', 1);
        $hold->update(['expires_at' => Registration::time()->subSecond()]);
        $this->post('/reservasi', $input)->assertSessionHasNoErrors()->assertRedirect('/daftar');
        $this->assertSame(1, Reservation::where('status', 'held')->count());
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_turnstile_is_checked_server_side_and_fails_closed(): void
    {
        [$i,$b,$a] = $this->fixture();
        config(['event.turnstile_local_bypass' => false, 'event.turnstile_secret_key' => 'synthetic-test-secret', 'event.turnstile_hostname' => 'event.test']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true, 'hostname' => 'wrong.test', 'action' => 'registration'])->push(['success' => true, 'hostname' => 'event.test', 'action' => 'registration'])]);
        $this->post('/reservasi', [...$this->input($i, $a), 'turnstile_token' => 'synthetic'])->assertSessionHasErrors('registration');
        $this->assertSame(0, Reservation::count());
        $this->post('/reservasi', [...$this->input($i, $a), 'turnstile_token' => 'synthetic'])->assertSessionHasErrors('registration');
        $this->post('/reservasi', [...$this->input($i, $a), 'turnstile_token' => 'synthetic'])->assertRedirect('/daftar');
        Http::assertSent(fn ($request) => $request['secret'] === 'synthetic-test-secret' && $request['response'] === 'synthetic');
    }

    public function test_admin_can_configure_empty_system_and_export_safely(): void
    {
        $u = $this->admin();
        $this->actingAs($u);
        $this->put('/admin/informasi', ['reservation_minutes' => 10, 'announcement' => 'Informasi uji', 'contacts' => [['name' => 'Panitia sintetis', 'whatsapp' => '081234567890']], 'race_pack_info' => 'Belum diumumkan', 'jersey_sizes' => ['M']])->assertSessionHasNoErrors()->assertRedirect('/admin/informasi');
        $this->put('/admin/faq', ['faqs' => [['question' => 'Pertanyaan uji?', 'answer' => 'Jawaban uji']]])->assertSessionHasNoErrors()->assertRedirect('/admin/faq');
        $this->post('/admin/data/institutions', ['name' => 'Umum/Perorangan (uji)', 'prefix' => '00', 'active' => true])->assertSessionHasNoErrors()->assertRedirect('/admin/instansi');
        $this->post('/admin/data/batches', ['name' => 'Batch uji', 'lane' => 'public', 'status' => 'draft', 'opens_at' => '2026-12-01T08:00', 'closes_at' => '2026-12-01T09:00'])->assertSessionHasNoErrors()->assertRedirect('/admin/batch');
        $b = Batch::firstOrFail();
        $this->assertSame('2026-12-01 08:00', $b->opens_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->post('/admin/data/allocations', ['batch_id' => $b->id, 'activity_id' => 1, 'participant_type_id' => 1, 'quota' => 10])->assertSessionHasNoErrors()->assertRedirect('/admin/alokasi');
        $this->post('/admin/data/booths', ['name' => 'Booth uji'])->assertSessionHasNoErrors()->assertRedirect('/admin/photo-booth');
        $this->get('/panel')->assertOk();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('settings.announcement', 'Informasi uji')->has('options', 0));
        $i = Institution::firstOrFail();
        $a = Allocation::firstOrFail();
        $b->update(['status' => 'open', 'opens_at' => Registration::time()->subHour(), 'closes_at' => Registration::time()->addHour()]);
        $s = app(Registration::class);
        $t = $this->issue($s, $s->reserve($this->input($i, $a), 'owner')->id, 'owner', [...$this->answers(), 'name' => '=HYPERLINK("uji")']);
        $book = $this->readSpreadsheet($this->get('/admin/peserta-ekspor')->assertOk()->streamedContent());
        $sheet = $book->getActiveSheet();
        $this->assertSame('=HYPERLINK("uji")', $sheet->getCell('C6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C6')->getDataType());
        $this->assertSame('081234567890', $sheet->getCell('E6')->getValue());
        $book->disconnectWorksheets();
        $this->get('/admin/peserta/'.$t->id)->assertOk()->assertJsonPath('answers.whatsapp', '081234567890');
        $booth = Booth::firstOrFail();
        $token = $booth->display_token;
        $this->post('/admin/booth/'.$booth->id.'/display')->assertSessionHasNoErrors()->assertRedirect('/admin/photo-booth');
        $this->get('/display/'.$token.'/state')->assertNotFound();
    }

    public function test_forbidden_session_cannot_confirm_someone_elses_hold(): void
    {
        [$i,$b,$a] = $this->fixture();
        $hold = app(Registration::class)->reserve($this->input($i, $a), 'different-owner');
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertForbidden();
        $this->delete('/reservasi/'.$hold->id)->assertForbidden();
        $this->assertSame('held', $hold->fresh()->status);
    }
}
