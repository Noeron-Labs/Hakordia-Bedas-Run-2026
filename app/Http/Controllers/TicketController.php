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

        return Inertia::render('Ticket', ['ticket' => [...$ops->poster($t), 'batch' => $t->batchName(), 'status' => $t->status], 'access' => $access, 'qr_code' => $t->status === 'valid' ? $t->qr_token : null, 'race_pack_info' => EventSetting::findOrFail(1)->racePackCollectionFor($t)]);
    }

    public function qr(string $access)
    {
        $t = $this->find($access);
        abort_unless($t->status === 'valid', 404);

        return response((new SvgWriter)->write(new QrCode(data: $t->qr_token, encoding: new Encoding('ISO-8859-1'), errorCorrectionLevel: ErrorCorrectionLevel::High, size: 360, margin: 40))->getString(), 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function image(string $access, Operations $ops)
    {
        return $this->download($access, $ops)->withHeaders(['Content-Disposition' => 'inline']);
    }

    public function download(string $access, Operations $ops)
    {
        $t = $this->find($access);
        abort_unless($t->status === 'valid', 404);
        $info = $ops->poster($t);
        $font = public_path('fonts/barlow-condensed-bold.ttf');
        $wrap = function (string $value, int $size, int $width) use ($font): array {
            $lines = [''];
            foreach (mb_str_split(str_replace(["\r\n", "\r"], "\n", $value)) as $character) {
                $last = count($lines) - 1;
                if ($character === "\n") {
                    $lines[] = '';

                    continue;
                }
                $box = imagettfbbox($size, 0, $font, $lines[$last].$character);
                if ($width < $box[2] - $box[0]) {
                    $space = mb_strrpos($lines[$last], ' ');
                    if ($space !== false) {
                        $carry = mb_substr($lines[$last], $space + 1).$character;
                        $lines[$last] = mb_substr($lines[$last], 0, $space);
                        $lines[] = ltrim($carry);
                    } else {
                        $lines[] = $character;
                    }
                } else {
                    $lines[$last] .= $character;
                }
            }

            return array_map('trim', $lines);
        };
        $batchLines = $wrap('Batch pendaftaran · '.$t->batchName(), 26, 820);
        $racePackInfo = EventSetting::findOrFail(1)->racePackCollectionFor($t)
            ?: 'Jadwal dan lokasi race pack collection belum diumumkan.';
        $pickupLines = $wrap($racePackInfo, 28, 780);
        $activityLines = $wrap($info['activity'], 28, 820);
        $nameSize = 34;
        $nameLines = $wrap($t->name, $nameSize, 820);
        while (count($nameLines) > 3 && $nameSize > 12) {
            $nameSize--;
            $nameLines = $wrap($t->name, $nameSize, 820);
        }
        $bibY = 315 + (count($nameLines) - 1) * 42 + 125;
        $activityTop = $bibY + 70;
        $batchTop = $activityTop + count($activityLines) * 38 + 30;
        $batchBottom = $batchTop + (count($batchLines) - 1) * 36;
        $qr = (new PngWriter)->write(new QrCode(data: $t->qr_token, encoding: new Encoding('ISO-8859-1'), errorCorrectionLevel: ErrorCorrectionLevel::High, size: 420, margin: 48))->getString();
        $qrImage = imagecreatefromstring($qr);
        $qrTop = $batchBottom + 26;
        $pickupTop = $qrTop + imagesy($qrImage) + 42;
        $pickupBottom = $pickupTop + 38 + count($pickupLines) * 42;
        $eventTop = $pickupBottom + 25;
        $height = $eventTop + 150;
        $im = imagecreatetruecolor(1000, $height);
        $background = imagecolorallocate($im, 255, 254, 248);
        $green = imagecolorallocate($im, 23, 60, 38);
        $muted = imagecolorallocate($im, 83, 101, 85);
        $line = imagecolorallocate($im, 220, 225, 211);
        $yellow = imagecolorallocate($im, 255, 208, 0);
        imagefill($im, 0, 0, $background);
        imagerectangle($im, 1, 1, 998, $height - 2, $line);
        imagefilledrectangle($im, 0, 0, 1000, 9, $green);
        imagefilledpolygon($im, [710, 0, 1000, 0, 1000, 9, 700, 9], $yellow);
        $logo = imagecreatefromwebp(public_path('assets/logo.webp'));
        imagecopyresampled($im, $logo, 220, 48, 0, 0, 560, 152, imagesx($logo), imagesy($logo));
        $text = function (string $value, int $size, int $y, int $color) use ($im, $font): void {
            $box = imagettfbbox($size, 0, $font, $value);
            $x = (1000 - ($box[2] - $box[0])) / 2;
            imagettftext($im, $size, 0, (int) $x, $y, $color, $font, $value);
        };
        $text('TIKET PESERTA · GRATIS', 22, 245, $muted);
        foreach ($nameLines as $index => $value) {
            $text($value, $nameSize, 315 + $index * 42, $green);
        }
        $bibSize = 88;
        do {
            $box = imagettfbbox($bibSize, 0, $font, $t->displayBib());
            if ($box[2] - $box[0] <= 820) {
                break;
            }
            $bibSize--;
        } while ($bibSize > 16);
        $text($t->displayBib(), $bibSize, $bibY, $green);
        imagefilledpolygon($im, [448, $bibY + 19, 560, $bibY + 19, 552, $bibY + 24, 440, $bibY + 24], $yellow);
        foreach ($activityLines as $index => $value) {
            $text($value, 28, $activityTop + $index * 38, $green);
        }
        foreach ($batchLines as $index => $value) {
            $text($value, 26, $batchTop + $index * 36, $muted);
        }
        imagecopy($im, $qrImage, intdiv(1000 - imagesx($qrImage), 2), $qrTop, 0, 0, imagesx($qrImage), imagesy($qrImage));
        imageline($im, 85, $pickupTop - 12, 915, $pickupTop - 12, $line);
        imagefilledrectangle($im, 85, $pickupTop + 10, 89, $pickupBottom - 16, $green);
        imagefilledrectangle($im, 85, $pickupTop + 10, 89, $pickupTop + 30, $yellow);
        foreach ($pickupLines as $index => $value) {
            imagettftext($im, 28, 0, 110, $pickupTop + 38 + $index * 42, $green, $font, $value);
        }
        imageline($im, 85, $eventTop - 12, 915, $eventTop - 12, $line);
        $text('HARI ACARA', 21, $eventTop + 25, $muted);
        $text('12 DESEMBER 2026 · 05.00 WIB', 28, $eventTop + 72, $green);
        $text('DOME BALE RAME, KABUPATEN BANDUNG', 24, $eventTop + 115, $muted);
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($logo);
        imagedestroy($qrImage);
        imagedestroy($im);

        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="tiket-'.$t->bib.'.png"']);
    }
}
