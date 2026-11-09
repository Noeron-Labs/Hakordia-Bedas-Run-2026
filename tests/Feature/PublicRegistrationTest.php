<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\EventSetting;
use App\Models\Institution;
use App\Models\ParticipantType;
use App\Models\Reservation;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class PublicRegistrationTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_public_form_only_offers_5k_and_server_sets_the_institution_without_trusting_the_browser(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        $other = Institution::create(['name' => 'Instansi Undangan Sintetis', 'prefix' => '06']);
        foreach ([2, 3] as $activity) {
            Allocation::create(['batch_id' => $batch->id, 'activity_id' => $activity, 'participant_type_id' => $public->participant_type_id, 'lane' => 'public', 'quota' => 10]);
        }
        $institution->update(['name' => 'Umum/Perorangan']);
        foreach (['/', '/daftar'] as $path) {
            $this->get($path)->assertInertia(fn (Assert $page) => $page->has('options', 1)->where('options.0.id', $public->id));
        }
        $this->get('/daftar')->assertInertia(fn (Assert $page) => $page->has('institutions', 0)->where('public_institution.name', 'Umum/Perorangan'));
        foreach (Allocation::where('lane', 'public')->where('activity_id', '!=', 1)->get() as $legacy) {
            $this->post('/reservasi', $this->input($institution, $legacy))->assertSessionHasErrors('registration');
        }
        $this->assertDatabaseCount('reservations', 0);
        $data = $this->input($institution, $public);
        unset($data['institution_id']);
        $this->post('/reservasi', $data)->assertSessionHasNoErrors()->assertRedirect('/daftar');
        $hold = Reservation::sole();
        $this->assertNull($hold->institution_id);
        $this->assertSame('Umum/Perorangan', $hold->institution_name);
        $this->assertSame($public->id, $hold->allocation_id);
        $this->post('/reservasi/'.$hold->id.'/konfirmasi', $this->answers())->assertSessionHasNoErrors();
        $this->approveSubmitted($hold->id);
        $this->assertSame('520001', Ticket::sole()->bib);
    }

    public function test_legacy_institution_settings_do_not_control_new_lane_capacity(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [$invitation] = $this->invitationFixture($batch, $institution);
        $service = app(Registration::class);
        EventSetting::findOrFail(1)->update(['public_institution_id' => null]);
        $institution->update(['active' => false, 'last_bib' => 999]);
        $this->assertSame('open', $service->options()[0]['state']);
        $this->assertSame('open', $service->options($invitation)[0]['state']);
        $this->occupyBibs('public');
        $this->assertSame(1, $service->options()[0]['available']);
        $hold = $service->reserve($this->input($institution, $public), 'owner');
        $this->assertSame('held', $service->options()[0]['state']);
        $service->cancel($hold->id, 'owner');
        $this->assertSame('open', $service->options()[0]['state']);
        $hold = $service->reserve($this->input($institution, $public), 'owner');
        $ticket = $this->issue($service, $hold->id, 'owner', $this->answers());
        $this->assertSame('529999', $ticket->bib);
        $this->assertSame('sold_out', $service->options()[0]['state']);
        $this->assertSame('open', $service->options($invitation)[0]['state']);
    }

    public function test_admin_prefix_changes_do_not_change_public_institution_label(): void
    {
        [$institution, , $public] = $this->fixture();
        $this->actingAs($this->admin());
        $this->put('/admin/bib-prefix', ['public' => '009', 'internal' => '53', 'inclusive' => '7'])->assertSessionHasNoErrors();
        $institution->update(['name' => 'Nama lama berubah']);
        $this->get('/daftar')->assertInertia(fn (Assert $page) => $page->where('public_institution.name', 'Umum/Perorangan'));
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $public), 'owner');
        $this->put('/admin/bib-prefix', ['public' => '010', 'internal' => '53', 'inclusive' => '7'])->assertSessionHasErrors('registration');
        $this->assertSame('0090001', $this->issue($service, $hold->id, 'owner', $this->answers())->bib);
    }

    public function test_only_active_admins_can_change_the_default_and_new_public_allocations_must_be_5k(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        $this->put('/admin/bib-prefix', ['public' => '52', 'internal' => '53', 'inclusive' => '7'])->assertRedirect('/masuk');
        foreach (['race_pack', 'booth', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => $role !== 'admin']))
                ->put('/admin/bib-prefix', ['public' => '52', 'internal' => '53', 'inclusive' => '7'])->assertForbidden();
        }
        $this->actingAs($this->admin());
        $payload = ['batch_id' => $batch->id, 'activity_id' => 2, 'participant_type_id' => $public->participant_type_id, 'quota' => 3];
        $this->post('/admin/data/allocations', $payload)->assertSessionHasErrors('registration');
        $this->put('/admin/data/allocations/'.$public->id, $payload)->assertSessionHasErrors('registration');
        $legacy = Allocation::create([...$payload, 'lane' => 'public']);
        $this->put('/admin/data/allocations/'.$legacy->id, [...$payload, 'quota' => 4])->assertSessionHasNoErrors();
        $this->assertSame(4, $legacy->fresh()->quota);
        $this->assertCount(1, app(Registration::class)->options());
    }

    public function test_existing_2k_hold_keeps_its_institution_expiry_and_bib_after_default_changes(): void
    {
        [$old, $batch, $public] = $this->fixture();
        $legacy = Allocation::create(['batch_id' => $batch->id, 'activity_id' => 2, 'participant_type_id' => $public->participant_type_id, 'lane' => 'public', 'quota' => 2]);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($old, $public), 'legacy');
        $this->markLegacy($hold, $old);
        $hold->update(['allocation_id' => $legacy->id]);
        $before = $hold->fresh()->getRawOriginal();
        $new = Institution::create(['name' => 'Umum/Perorangan Baru', 'prefix' => '06']);
        EventSetting::findOrFail(1)->update(['public_institution_id' => $new->id]);
        $this->withSession(['registration_owner' => 'legacy'])->get('/daftar')->assertInertia(fn (Assert $page) => $page
            ->has('options', 1)->where('options.0.id', $public->id)->where('reservation_option.id', $legacy->id)
            ->where('reservation_option.activity', 'Inclusive Walk 2K')->where('institutions.0.id', $old->id));
        $this->assertSame($hold->id, $service->reserve($this->input($old, $legacy), 'legacy')->id);
        $this->assertSame($before, $hold->fresh()->getRawOriginal());
        $ticket = $this->issue($service, $hold->id, 'legacy', $this->answers());
        $this->assertSame($legacy->id, $ticket->allocation_id);
        $this->assertSame($old->id, $ticket->institution_id);
        $this->assertSame('05001', $ticket->bib);
        $this->assertSame($ticket->id, $this->issue($service, $hold->id, 'legacy', $this->answers())->id);
        $this->assertSame(0, $new->fresh()->last_bib);
    }

    public function test_migration_keeps_operational_rows_and_only_updates_untouched_default_faq(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        $institution->update(['name' => 'Umum/Perorangan']);
        $legacy = Allocation::create(['batch_id' => $batch->id, 'activity_id' => 3, 'participant_type_id' => $public->participant_type_id, 'lane' => 'public', 'quota' => 3]);
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $public), 'old');
        $ticket = $this->issue($service, $hold->id, 'old', $this->answers());
        $pending = $service->reserve($this->input($institution, $public, 2), 'pending');
        $pending->update(['allocation_id' => $legacy->id]);
        $migration = require database_path('migrations/2026_11_03_000007_restrict_public_registration_to_5k.php');
        $migration->down();
        $defaultFaqs = require database_path('migrations/2026_11_03_000006_move_default_faqs_to_database.php');
        EventSetting::findOrFail(1)->update(['faqs' => [['question' => 'FAQ khusus?', 'answer' => 'Konten panitia tidak diubah.']]]);
        $defaultFaqs->up();
        $before = [];
        foreach (['institutions', 'allocations', 'reservations', 'tickets'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $migration->up();
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertSame($institution->id, EventSetting::findOrFail(1)->public_institution_id);
        $this->assertSame([1], ParticipantType::where('code', 'public')->firstOrFail()->activity_ids);
        $this->assertSame([1, 2, 3], ParticipantType::where('code', 'internal')->firstOrFail()->activity_ids);
        $faqs = EventSetting::findOrFail(1)->faqs;
        $this->assertSame('Konten panitia tidak diubah.', $faqs[5]['answer']);
        // Kasus ini mengulang migrasi lama; penggantian nama terbaru diuji terpisah.
        $this->assertStringContainsString('Umum hanya dapat mendaftar BEDAS RUN 5K', $faqs[1]['answer']);
        $this->assertSame($ticket->id, $this->issue($service, $hold->id, 'old', $this->answers())->id);
    }
}
