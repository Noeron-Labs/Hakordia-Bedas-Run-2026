<?php

namespace Tests\Feature;

use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Process\Process;
use Tests\Support\EventFixture;
use Tests\TestCase;

class TicketQrTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_downloaded_ticket_decodes_known_failing_and_random_token_patterns(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $service = app(Registration::class);
        $hold = $service->reserve($this->input($institution, $allocation), 'owner');
        $ticket = $this->issue($service, $hold->id, 'owner', $this->answers());
        $tokens = ['3ee6044d04d40a403c343acefc11360afde39d67c207fdf66ee1dffc509c046a', 'c7e4c387601ff7ba0e694c80aa21e92ffe90d3c8791e9759ec318283f4984119', 'dceeea9403491a8d899b047ffb19df4fbe8a936e36a3e33a0ae7f9f8755c19d9', str_repeat('b', 64), 'd55998cd519c3e0dea0929c3be45e679159b92cc9165d66105de613675185c8d'];
        for ($n = 0; $n < 6; $n++) {
            $tokens[] = bin2hex(random_bytes(32));
        }
        foreach ($tokens as $token) {
            $ticket->update(['qr_token' => $token, 'qr_hash' => hash('sha256', $token)]);
            $response = $this->get('/tiket/'.$ticket->access_token.'/unduh')->assertOk();
            $image = imagecreatefromstring($response->getContent());
            $luminance = '';
            for ($y = 0; $y < imagesy($image); $y++) {
                for ($x = 0; $x < imagesx($image); $x++) {
                    $pixel = imagecolorat($image, $x, $y);
                    $luminance .= chr(((($pixel >> 16) & 255) + 2 * (($pixel >> 8) & 255) + ($pixel & 255)) >> 2);
                }
            }
            $decoder = new Process(['node', base_path('tests/Support/decode-qr.mjs'), (string) imagesx($image), (string) imagesy($image), $token], base_path());
            $decoder->setInput($luminance);
            $decoder->mustRun();
            $this->assertSame('QR cocok', trim($decoder->getOutput()));
            imagedestroy($image);
        }
    }
}
