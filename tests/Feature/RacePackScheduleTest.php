<?php

namespace Tests\Feature;

use App\Models\EventSetting;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;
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
            $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $page) => $page->where('race_pack_info', $expected)->where('ticket.batch', $batch->name));
            $this->withSession(['ticket_lookup' => ['identity' => $ticket->identity_id, 'expires_at' => now()->addMinutes(15)->timestamp]])
                ->get('/cek-tiket')->assertInertia(fn (Assert $page) => $page->where('race_pack_info', $expected)->where('result.status', 'valid')->where('result.ticket.batch', $batch->name));
            if ($allocation->lane === 'internal') {
                $settings->update(['race_pack_invitation_info' => null]);
                $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $page) => $page->where('race_pack_info', null));
                $this->get('/cek-tiket')->assertInertia(fn (Assert $page) => $page->where('race_pack_info', null));
            }
        }
    }

    public function test_png_preserves_a_readable_qr_with_batch_and_multiline_or_maximum_pickup_information(): void
    {
        [$institution, $batch, $allocation] = $this->fixture();
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $ticket = $this->issue($service, $hold->id, 'owner', $this->answers());
        $normalHeight = 0;
        foreach ([false, true] as $long) {
            $batch->update(['name' => $long ? str_repeat('Batch Panjang ', 10) : 'Hakordia Batch 3 (sintetis)']);
            $ticket->update(['name' => $long ? str_repeat('W', 150) : 'Peserta Uji Sintetis']);
            EventSetting::findOrFail(1)->update(['race_pack_info' => $long
                ? mb_substr(str_repeat('Informasi lokasi pengambilan race pack sintetis. ', 70), 0, 3000)
                : "Pengambilan Race Pack Collection bagi peserta umum dilaksanakan pada:\n10 Desember 2026\nDome Bale Rame, Kabupaten Bandung."]);
            $png = $this->get('/tiket/'.$ticket->access_token.'/unduh')->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
            $display = $this->get('/tiket/'.$ticket->access_token.'/gambar')->assertOk()
                ->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'inline');
            $this->assertSame($png, $display->getContent());
            $this->assertStringContainsString('no-store', $display->headers->get('Cache-Control'));
            $image = imagecreatefromstring($png);
            $this->assertSame(1000, imagesx($image));
            $this->assertGreaterThan($long ? $normalHeight : 1000, imagesy($image));
            $this->assertLessThan(6000, imagesy($image));
            $normalHeight = imagesy($image);
            $luminance = '';
            for ($y = 0; $y < imagesy($image); $y++) {
                for ($x = 0; $x < imagesx($image); $x++) {
                    $pixel = imagecolorat($image, $x, $y);
                    $luminance .= chr(((($pixel >> 16) & 255) + 2 * (($pixel >> 8) & 255) + ($pixel & 255)) >> 2);
                }
            }
            $decoder = new Process(['node', base_path('tests/Support/decode-qr.mjs'), (string) imagesx($image), (string) imagesy($image), $ticket->qr_token], base_path());
            $decoder->setInput($luminance);
            $decoder->mustRun();
            $this->assertSame('QR cocok', trim($decoder->getOutput()));
            file_put_contents(sys_get_temp_dir().'/hakordia-ticket-layout-'.($long ? 'long' : 'normal').'.png', $png);
            imagedestroy($image);
        }
    }

    public function test_ticket_collection_sentence_uses_each_lane_and_preserves_custom_information(): void
    {
        [$institution, $batch, $public] = $this->fixture();
        [, , $grant, $internal] = $this->invitationFixture($batch);
        $settings = EventSetting::findOrFail(1);
        $settings->update([
            'race_pack_info' => "Pengambilan Race Pack Collection bagi peserta umum dilaksanakan pada:\n10 Desember 2026\nDome Bale Rame, Kabupaten Bandung.",
            'race_pack_invitation_info' => "Pengambilan Race Pack Collection peserta undangan dilaksanakan pada:\n9–10 Desember 2026\nDi Gedung Contoh.",
        ]);
        $service = app(Registration::class);
        foreach ([[$public, null, '10 Desember 2026 di Dome Bale Rame, Kabupaten Bandung.'], [$internal[0], $grant, '9–10 Desember 2026 di Gedung Contoh.']] as $index => [$allocation, $access, $expected]) {
            $hold = $service->reserve($this->input($institution, $allocation, $index + 1), 'owner'.$index, $access);
            $ticket = $this->issue($service, $hold->id, 'owner'.$index, $this->answers());
            $sentence = 'Race pack collection akan dilaksanakan pada tanggal '.$expected;
            $this->assertSame($sentence, $settings->racePackCollectionFor($ticket));
            $this->get('/tiket/'.$ticket->access_token)->assertInertia(fn (Assert $page) => $page->where('race_pack_info', $sentence));
        }
        $custom = "9 Desember 2026\n08.00–16.00 WIB\nGedung Contoh. Bawa surat kuasa.";
        $settings->update(['race_pack_invitation_info' => $custom]);
        $this->assertSame($custom, $settings->racePackCollectionFor($ticket));
        $this->assertSame($custom, $settings->fresh()->race_pack_invitation_info);
        $settings->update(['race_pack_invitation_info' => null]);
        $this->assertNull($settings->racePackCollectionFor($ticket));
    }
}
