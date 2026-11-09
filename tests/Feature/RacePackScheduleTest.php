<?php

namespace Tests\Feature;

use App\Models\EventSetting;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RacePackScheduleTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_admin_can_save_separate_schedules_and_clear_invitation_without_changing_public(): void
    {
        $settings = EventSetting::findOrFail(1);
        $settings->update(['race_pack_info' => 'Jadwal Umum lama sintetis', 'race_pack_invitation_info' => null]);
        $this->assertNull($settings->fresh()->race_pack_invitation_info);
        $this->actingAs($this->admin());
        $payload = ['reservation_minutes' => 10, 'jersey_sizes' => ['M'], 'race_pack_info' => 'Jadwal Umum sintetis', 'race_pack_invitation_info' => 'Jadwal Undangan sintetis'];
        $this->put('/admin/informasi', $payload)->assertSessionHasNoErrors()->assertRedirect('/admin/informasi');
        foreach (['/', '/admin/informasi'] as $url) {
            $this->get($url)->assertInertia(fn (Assert $page) => $page
                ->where('settings.race_pack_info', $payload['race_pack_info'])
                ->where('settings.race_pack_invitation_info', $payload['race_pack_invitation_info']));
        }
        $this->put('/admin/informasi', [...$payload, 'race_pack_invitation_info' => ''])->assertSessionHasNoErrors();
        $this->assertNull($settings->fresh()->race_pack_invitation_info);
        $this->assertSame($payload['race_pack_info'], $settings->fresh()->race_pack_info);
    }

    public function test_invalid_schedule_does_not_overwrite_either_schedule(): void
    {
        EventSetting::findOrFail(1)->update(['race_pack_info' => 'Umum sintetis', 'race_pack_invitation_info' => 'Undangan sintetis']);
        $this->actingAs($this->admin())->put('/admin/informasi', [
            'reservation_minutes' => 10, 'jersey_sizes' => ['M'],
            'race_pack_info' => 'Tidak boleh tersimpan', 'race_pack_invitation_info' => str_repeat('x', 3001),
        ])->assertSessionHasErrors('race_pack_invitation_info')->assertRedirect('/admin/informasi');
        $this->assertSame('Umum sintetis', EventSetting::findOrFail(1)->race_pack_info);
        $this->assertSame('Undangan sintetis', EventSetting::findOrFail(1)->race_pack_invitation_info);
    }

    public function test_ticket_and_nik_lookup_show_schedule_for_the_ticket_lane(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [, , $grant, $internal] = $this->invitationFixture($batch);
        $settings = EventSetting::findOrFail(1);
        $settings->update(['race_pack_info' => 'Jadwal Umum sintetis', 'race_pack_invitation_info' => 'Jadwal Undangan sintetis']);
        $service = app(Registration::class);
        foreach ([[$public, null, 'Jadwal Umum sintetis'], [$internal[0], $grant, 'Jadwal Undangan sintetis']] as $index => [$allocation, $access, $expected]) {
            $hold = $service->reserve($this->input($institution, $allocation, $index + 1), 'owner'.$index, $access);
            $ticket = $this->issue($service, $hold->id, 'owner'.$index, $this->answers());
            $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $page) => $page->where('race_pack_info', $expected));
            $this->withSession(['ticket_lookup' => ['identity' => $ticket->identity_id, 'expires_at' => now()->addMinutes(15)->timestamp]])
                ->get('/cek-tiket')->assertInertia(fn (Assert $page) => $page->where('race_pack_info', $expected)->where('result.status', 'valid'));
            if ($allocation->lane === 'internal') {
                $settings->update(['race_pack_invitation_info' => null]);
                $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $page) => $page->where('race_pack_info', null));
                $this->get('/cek-tiket')->assertInertia(fn (Assert $page) => $page->where('race_pack_info', null));
            }
        }
    }
}
