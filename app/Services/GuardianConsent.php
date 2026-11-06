<?php

namespace App\Services;

use App\Models\Submission;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class GuardianConsent
{
    public static function required(string $birthDate): bool
    {
        return CarbonImmutable::parse($birthDate, 'Asia/Jakarta')->addYears(17)->isAfter(CarbonImmutable::parse(config('event.date'), 'Asia/Jakarta'));
    }

    public function receive(array $data, callable $submit): Submission
    {
        $birthRules = ['birth_date' => 'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Jakarta')->format('Y-m-d')];
        $rules = [];
        $people = ['' => $data];
        if ($data['has_companion'] ?? false) {
            $people['companion.'] = $data['companion'] ?? [];
        }
        foreach ($people as $prefix => $person) {
            $validator = Validator::make($person, $birthRules);
            if ($validator->fails()) {
                throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($messages, $key) => [$prefix.$key => $messages])->all());
            }
            $rules[$prefix.'guardian_consent'] = [self::required($person['birth_date']) ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'];
        }
        Validator::make($data, $rules, [
            '*.required' => 'Unggah surat persetujuan orang tua/wali untuk peserta yang belum 17 tahun pada hari acara.',
            '*.file' => 'Pilih berkas surat persetujuan orang tua/wali.',
            '*.mimes' => 'Gunakan berkas PDF, JPG, atau PNG.',
            '*.extensions' => 'Gunakan berkas PDF, JPG, atau PNG.',
            '*.max' => 'Ukuran surat persetujuan maksimal 5 MB.',
        ])->validate();
        $paths = [];
        $committed = false;
        try {
            $data = $this->store($data, $paths);
            if ($data['has_companion'] ?? false) {
                $data['companion'] = $this->store($data['companion'], $paths);
            }
            $submission = $submit($data);
            $committed = true;
            // Retry dapat mengembalikan paket lama; berkas kiriman ulang tidak disimpan dua kali.
            if ($paths) {
                $used = $submission->package()->map(fn ($member) => $member->private_data['guardian_document']['path'] ?? null)->all();
                Storage::disk('local')->delete(array_values(array_diff($paths, $used)));
            }

            return $submission;
        } catch (Throwable $error) {
            if (! $committed) {
                Storage::disk('local')->delete($paths);
            }
            throw $error;
        }
    }

    private function store(array $person, array &$paths): array
    {
        $file = $person['guardian_consent'] ?? null;
        unset($person['guardian_consent'], $person['guardian_document']);
        if (self::required($person['birth_date']) && $file instanceof UploadedFile) {
            $path = 'guardian-consents/'.Str::uuid().'.enc';
            $paths[] = $path;
            if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()), ['visibility' => 'private'])) {
                Registration::fail('Surat persetujuan belum dapat disimpan. Coba kirim kembali.');
            }
            $person['guardian_document'] = ['path' => $path, 'mime' => $file->getMimeType(), 'extension' => $file->extension()];
        }

        return $person;
    }

    public function prune(): int
    {
        return app(Registration::class)->locked(function () {
            $used = Submission::query()->select('private_data')->cursor()->map(fn ($member) => $member->private_data['guardian_document']['path'] ?? null)->filter()->all();
            $disk = Storage::disk('local');
            $count = 0;
            foreach ($disk->files('guardian-consents') as $path) {
                if ($disk->lastModified($path) < now()->subDay()->timestamp && ! in_array($path, $used, true)) {
                    $count += $disk->delete($path) ? 1 : 0;
                }
            }

            return $count;
        });
    }
}
