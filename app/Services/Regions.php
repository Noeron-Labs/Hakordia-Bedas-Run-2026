<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class Regions
{
    public static function rules(bool $required = true): array
    {
        $presence = $required ? 'required' : 'nullable';

        return [
            'gender' => "$presence|in:Laki-laki,Perempuan",
            'province_id' => [$presence, 'string', 'regex:/^[0-9]{2}$/'],
            'regency_id' => [$presence, 'string', 'regex:/^[0-9]{2}\.[0-9]{2}$/'],
            'district_id' => [$presence, 'string', 'regex:/^[0-9]{2}\.[0-9]{2}\.[0-9]{2}$/'],
            'village_id' => [$presence, 'string', 'regex:/^[0-9]{2}\.[0-9]{2}\.[0-9]{2}\.[0-9]{4}$/'],
        ];
    }

    public static function cacheKey(string $path): string
    {
        return 'emsifa:'.hash('sha256', config('services.emsifa.url').'/'.$path);
    }

    public function data(string $path): array
    {
        try {
            return Cache::store(config('services.emsifa.cache_store'))->remember(self::cacheKey($path), now()->addDay(), function () use ($path) {
                $data = Http::acceptJson()->connectTimeout(3)->timeout(8)
                    ->get(rtrim(config('services.emsifa.url'), '/').'/'.$path.'.json')->throw()->json('data');
                if (! is_array($data)) {
                    throw new \UnexpectedValueException('Format wilayah tidak sesuai.');
                }
                if (array_is_list($data)) {
                    foreach ($data as $row) {
                        if (! is_array($row) || ! is_string($row['id'] ?? null) || ! is_string($row['name'] ?? null)) {
                            throw new \UnexpectedValueException('Format wilayah tidak sesuai.');
                        }
                    }
                }

                return $data;
            });
        } catch (\Exception $exception) {
            throw ValidationException::withMessages(['village_id' => 'Data wilayah belum dapat dimuat. Coba lagi; isian Anda tetap tersimpan.']);
        }
    }

    public function address(array $input): array
    {
        $village = $this->data('villages/'.$input['village_id']);
        $result = [];
        foreach (['province', 'regency', 'district', 'village'] as $level) {
            $region = $level === 'village' ? $village : ($village[$level] ?? []);
            if (($region['id'] ?? null) !== $input[$level.'_id'] || ! is_string($region['name'] ?? null)) {
                throw ValidationException::withMessages([$level.'_id' => 'Pilihan wilayah tidak sesuai. Pilih kembali provinsi hingga kelurahan/desa.']);
            }
            $result[$level.'_id'] = $region['id'];
            $result[$level] = $region['name'];
        }

        return $result;
    }
}
