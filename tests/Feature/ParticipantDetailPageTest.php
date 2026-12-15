<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class ParticipantDetailPageTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_list_only_sends_fixed_columns_and_detail_opens_its_own_page_with_template_fields(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $hold = $s->reserve($this->input($i, $a), 'owner');
        $submission = $s->submit($hold->id, 'owner', [...$this->answers(), 'medical_history' => 'Kesehatan sintetis terbatas', 'province' => 'Jawa Barat', 'regency' => 'Kota Bandung', 'district' => 'Kecamatan Sintetis', 'village' => 'Kelurahan Sintetis']);
        $ticket = $s->approve($submission->id, $this->reviewer());
        $admin = $this->admin();
        app(Operations::class)->collect($ticket->qr_token, $admin->id, ['collection_method' => 'self', 'representative_note' => 'Catatan peserta sendiri']);
        $this->actingAs($admin)->get('/admin/peserta')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $p) => $p->component('Participants')->has('tickets.data.0', 12)->where('tickets.data.0.ticket_state', 'valid')
                ->where('tickets.data.0.can_collect_race_pack', false)
                ->where('tickets.data.0.nik', $this->input($i, $a)['nik'])->where('tickets.data.0.bib', 'M5 520001')->where('tickets.data.0.validation_status', 'Valid')
                ->where('tickets.from', 1)->where('tickets.current_page', 1)->missing('columns')->missing('tickets.data.0.whatsapp')
                ->missing('tickets.data.0.medical_history')->missing('tickets.data.0.pickup_note')->missing('tickets.data.0.qr_token'));
        $url = '/admin/detail-peserta/'.$submission->id.'?lane=public&page=2&no=31&return_to=https://example.test';
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $p) => $p->component('ParticipantDetail')->has('participant', 30)->has('columns', 29)
                ->where('participant.no', '31')->where('participant.nik', $this->input($i, $a)['nik'])->where('participant.name', $ticket->name)
                ->where('participant.blood_type', 'Tidak tahu')->where('participant.birth_date', '2000-01-01')->where('participant.whatsapp', '081234567890')
                ->where('participant.province', 'Jawa Barat')->where('participant.gender', 'Laki-laki')->where('participant.role', 'Peserta utama')
                ->where('participant.pickup_status', 'Sudah diambil')->where('participant.pickup_method', 'Diambil sendiri')
                ->where('participant.pickup_representative_name', null)->where('participant.pickup_representative_whatsapp', null)
                ->where('participant.pickup_note', 'Catatan peserta sendiri')->missing('participant.medical_history')->missing('participant.qr_token')
                ->missing('participant.private_data')->missing('participant.answers_cipher')->where('back_url', '/admin/peserta?lane=public&page=2'));
        $this->assertDatabaseHas('audits', ['action' => 'participant.viewed', 'subject' => $submission->id, 'user_id' => $admin->id]);

    }

    public function test_direct_detail_without_list_context_and_pending_rejected_participants_work(): void
    {
        [$i, , $a] = $this->fixture();
        $s = app(Registration::class);
        $pending = $s->submit($s->reserve($this->input($i, $a), 'owner')->id, 'owner', $this->answers());
        $this->actingAs($this->admin());
        $url = '/admin/detail-peserta/'.$pending->id;
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('back_url', '/admin/peserta')->where('participant.no', null)
            ->where('participant.validation_status', 'Menunggu')->where('participant.ticket_status', 'Belum terbit')->where('participant.pickup_status', 'Belum ada tiket'));
        $s->reject($pending->id, $this->reviewer(), 'Alasan sintetis');
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('participant.validation_status', 'Ditolak')->where('participant.rejection_reason', 'Alasan sintetis')->where('participant.bib', null));
        foreach (['page=0', 'no=-1', 'lane=unknown'] as $query) {
            $this->getJson($url.'?'.$query)->assertUnprocessable();
        }
    }

    public function test_detail_requires_active_admin_and_unknown_participant_is_not_found(): void
    {
        $url = '/admin/detail-peserta/'.Str::uuid();
        $this->get($url)->assertRedirect('/masuk');
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]))->get($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'active' => false]))->get($url)->assertForbidden();
        $this->actingAs($this->admin())->get($url)->assertNotFound();
        $this->get('/admin/detail-peserta/not-a-uuid')->assertNotFound();
    }
}
