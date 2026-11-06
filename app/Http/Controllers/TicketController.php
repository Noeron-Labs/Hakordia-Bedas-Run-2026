<?php

namespace App\Http\Controllers;

use App\Models\EventSetting;
use App\Models\Ticket;
use App\Services\Operations;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Inertia\Inertia;

class TicketController extends Controller
{
    private function find(string $access): Ticket
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $access), 404);

        return Ticket::where('access_hash', hash('sha256', $access))->firstOrFail();
    }

    public function show(string $access, Operations $ops)
    {
        $t = $this->find($access);

        return Inertia::render('Ticket', ['ticket' => [...$ops->poster($t), 'status' => $t->status], 'access' => $access, 'qr_code' => $t->status === 'valid' ? $t->qr_token : null, 'race_pack_info' => EventSetting::findOrFail(1)->racePackInfoFor($t)]);
    }

    public function qr(string $access)
    {
        $t = $this->find($access);
        abort_unless($t->status === 'valid', 404);

        return response((new SvgWriter)->write(new QrCode(data: $t->qr_token, encoding: new Encoding('ISO-8859-1'), errorCorrectionLevel: ErrorCorrectionLevel::High, size: 360, margin: 40))->getString(), 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function download(string $access, Operations $ops)
    {
        $t = $this->find($access);
        abort_unless($t->status === 'valid', 404);
        $info = $ops->poster($t);
        $im = imagecreatetruecolor(1000, 1500);
        $cream = imagecolorallocate($im, 255, 251, 234);
        $green = imagecolorallocate($im, 24, 103, 52);
        $yellow = imagecolorallocate($im, 255, 209, 0);
        imagefill($im, 0, 0, $cream);
        imagefilledrectangle($im, 0, 0, 1000, 15, $yellow);
        $logo = imagecreatefromwebp(public_path('assets/logo.webp'));
        imagecopyresampled($im, $logo, 90, 65, 0, 0, 820, 225, imagesx($logo), imagesy($logo));
        $font = public_path('fonts/barlow-condensed-bold.ttf');
        $text = function ($value, $size, $y, $color) use ($im, $font) {
            $box = imagettfbbox($size, 0, $font, $value);
            $x = (1000 - ($box[2] - $box[0])) / 2;
            imagettftext($im, $size, 0, (int) $x, $y, $color, $font, $value);
        };
        $text('TIKET PESERTA • GRATIS', 27, 350, $green);
        $size = 32;
        do {
            $lines = [''];
            foreach (mb_str_split($t->name) as $character) {
                $last = count($lines) - 1;
                $box = imagettfbbox($size, 0, $font, $lines[$last].$character);
                if ($box[2] - $box[0] > 820) {
                    $lines[] = $character;
                } else {
                    $lines[$last] .= $character;
                }
            }
            if (count($lines) <= 3) {
                break;
            }
            $size--;
        } while ($size >= 16);
        foreach ($lines as $i => $line) {
            $text(trim($line), $size, 410 + $i * 45, $green);
        }
        $bibSize = 88;
        do {
            $box = imagettfbbox($bibSize, 0, $font, $t->displayBib());
            if ($box[2] - $box[0] <= 820) {
                break;
            }
            $bibSize--;
        } while ($bibSize > 16);
        $text($t->displayBib(), $bibSize, 650, $green);
        $text($info['activity'], 28, 715, $green);
        $qr = (new PngWriter)->write(new QrCode(data: $t->qr_token, encoding: new Encoding('ISO-8859-1'), errorCorrectionLevel: ErrorCorrectionLevel::High, size: 420, margin: 48))->getString();
        $qrImage = imagecreatefromstring($qr);
        imagecopy($im, $qrImage, intdiv(1000 - imagesx($qrImage), 2), 760, 0, 0, imagesx($qrImage), imagesy($qrImage));
        $text('12 DESEMBER 2026 • 05.00 WIB', 28, 1300, $green);
        $text('DOME BALE RAME, KABUPATEN BANDUNG', 25, 1350, $green);
        $text('Simpan tiket ini untuk race pack dan photo booth.', 22, 1420, $green);
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);

        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="tiket-'.$t->bib.'.png"']);
    }
}
