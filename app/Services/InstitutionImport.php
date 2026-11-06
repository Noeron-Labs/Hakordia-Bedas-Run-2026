<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use ZipArchive;

class InstitutionImport
{
    public function preview(UploadedFile $file, int $user): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            $this->fail('File bukan Excel .xlsx yang dapat dibaca.');
        }
        $expanded = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $expanded += $zip->statIndex($i)['size'];
        }
        $tooLarge = $zip->numFiles > 1000 || $expanded > 20 * 1024 * 1024;
        $zip->close();
        if ($tooLarge) {
            $this->fail('Isi Excel terlalu besar. Batas isi terurai 20 MB dan 1.000 entri arsip.');
        }
        try {
            $reader = new Xlsx;
            $sheets = $reader->listWorksheetInfo($file->getRealPath());
            if (count($sheets) !== 1 || $sheets[0]['totalRows'] > 5001 || $sheets[0]['totalColumns'] > 1) {
                $this->fail('Gunakan satu sheet, satu kolom nama_instansi, dan maksimal 5.000 baris data.');
            }
            $reader->setReadEmptyCells(false);
            $book = $reader->load($file->getRealPath());
            $sheet = $book->getActiveSheet();
            if ($sheet->getCell('A1')->getDataType() === DataType::TYPE_FORMULA || str_replace(' ', '_', Institution::nameKey((string) $sheet->getCell('A1')->getValue())) !== 'nama_instansi') {
                $this->fail('Judul kolom A1 harus nama_instansi. Gunakan template yang disediakan.');
            }
            $known = Institution::whereNotNull('name_key')->pluck('id', 'name_key')->all();
            $seen = [];
            $rows = [];
            $counts = ['new' => 0, 'existing' => 0, 'duplicate' => 0, 'invalid' => 0, 'blank' => 0];
            for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
                $cell = $sheet->getCell('A'.$row);
                $value = $cell->getValue();
                if ($value === null || (is_string($value) && Institution::cleanName($value) === '')) {
                    $counts['blank']++;

                    continue;
                }
                $name = is_string($value) && $cell->getDataType() !== DataType::TYPE_FORMULA ? Institution::cleanName($value) : '';
                $key = Institution::nameKey($name);
                $reason = null;
                if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                    $reason = 'Formula Excel tidak diperbolehkan.';
                } elseif ($name === '' || mb_strlen($name) > 150 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
                    $reason = 'Nama harus berupa teks 1–150 karakter tanpa karakter kontrol.';
                }
                $status = $reason ? 'invalid' : (isset($seen[$key]) ? 'duplicate' : (isset($known[$key]) ? 'existing' : 'new'));
                if (! $reason) {
                    $seen[$key] = true;
                }
                $rows[] = ['row' => $row, 'name' => mb_substr($name, 0, 160), 'status' => $status, 'reason' => $reason];
                $counts[$status]++;
            }
            $book->disconnectWorksheets();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            $this->fail('Excel tidak dapat dibaca. Simpan ulang sebagai .xlsx memakai template.');
        }
        if (! $rows) {
            $this->fail('File belum berisi nama instansi.');
        }
        $disk = Storage::disk('local');
        foreach ($disk->files('institution-imports') as $path) {
            if ($disk->lastModified($path) < now()->subMinutes(30)->timestamp) {
                $disk->delete($path);
            }
        }
        $preview = ['id' => (string) Str::uuid(), 'user' => $user, 'expires_at' => now()->addMinutes(30)->timestamp, 'counts' => $counts, 'rows' => $rows];
        if (! $disk->put('institution-imports/'.$preview['id'].'.json', json_encode($preview, JSON_THROW_ON_ERROR))) {
            $this->fail('Pratinjau belum dapat disimpan. Coba lagi.');
        }

        return $preview;
    }

    public function read(?string $id, int $user, bool $allowExpired = false): ?array
    {
        if (! $id || ! Str::isUuid($id)) {
            return null;
        }
        $disk = Storage::disk('local');
        $path = 'institution-imports/'.$id.'.json';
        $contents = $disk->get($path);
        if ($contents === null) {
            return null;
        }
        $preview = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if ($preview['user'] !== $user || (! $allowExpired && $preview['expires_at'] <= now()->timestamp)) {
            return null;
        }

        return $preview;
    }

    public function commit(array $preview, int $user): array
    {
        return app(Registration::class)->locked(function () use ($preview, $user) {
            abort_unless(User::whereKey($user)->where('active', true)->where('role', 'admin')->exists(), 403);
            if ($previous = Audit::where('action', 'institutions.imported')->where('subject', $preview['id'])->where('user_id', $user)->first()) {
                return json_decode($previous->reason, true, flags: JSON_THROW_ON_ERROR);
            }
            // Baca ulang setelah lock agar request yang sempat membaca pratinjau sebelum pembatalan tidak bisa mengimpor.
            $preview = $this->read($preview['id'], $user);
            if (! $preview) {
                $this->fail('Pratinjau dibatalkan, berubah, atau kedaluwarsa. Unggah ulang dan periksa file.');
            }
            if ($preview['user'] !== $user || $preview['expires_at'] <= now()->timestamp || $preview['counts']['invalid'] > 0) {
                $this->fail('Pratinjau kedaluwarsa atau masih memiliki baris bermasalah. Unggah ulang file yang sudah diperbaiki.');
            }
            $result = ['inserted' => 0, 'skipped' => $preview['counts']['existing'] + $preview['counts']['duplicate']];
            foreach ($preview['rows'] as $row) {
                if ($row['status'] !== 'new') {
                    continue;
                }
                $institution = Institution::firstOrCreate(['name_key' => Institution::nameKey($row['name'])], ['name' => $row['name'], 'active' => true]);
                $result[$institution->wasRecentlyCreated ? 'inserted' : 'skipped']++;
            }
            Audit::create(['user_id' => $user, 'action' => 'institutions.imported', 'subject' => $preview['id'], 'reason' => json_encode($result, JSON_THROW_ON_ERROR)]);

            return $result;
        });
    }

    public function cancel(string $id, int $user): void
    {
        app(Registration::class)->locked(function () use ($id, $user) {
            abort_unless(User::whereKey($user)->where('active', true)->where('role', 'admin')->exists(), 403);
            if (Audit::where('action', 'institutions.imported')->where('subject', $id)->exists()) {
                $this->fail('Impor sudah selesai. Instansi yang telah disimpan tidak dapat dibatalkan melalui pratinjau.');
            }
            if (Audit::where('action', 'institutions.import_cancelled')->where('subject', $id)->where('user_id', $user)->exists()) {
                return;
            }
            if (! $this->read($id, $user, allowExpired: true)) {
                $this->fail('Pratinjau sudah tidak tersedia. Muat ulang untuk memeriksa status terbaru.');
            }
            if (! Storage::disk('local')->delete('institution-imports/'.$id.'.json')) {
                $this->fail('Pratinjau belum dapat dibatalkan. Coba lagi.');
            }
            Audit::create(['user_id' => $user, 'action' => 'institutions.import_cancelled', 'subject' => $id]);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
