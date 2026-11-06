<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;

trait RegionFixture
{
    protected function regionResponses(): array
    {
        return [
            'provinces' => [['id' => '32', 'name' => 'Jawa Barat'], ['id' => '31', 'name' => 'DKI Jakarta']],
            'regencies/32' => [['id' => '32.73', 'name' => 'Kota Bandung']],
            'districts/32.73' => [['id' => '32.73.01', 'name' => 'Sukasari']],
            'villages/32.73.01' => [['id' => '32.73.01.1001', 'name' => 'Sukarasa']],
            'villages/32.73.01.1001' => ['id' => '32.73.01.1001', 'name' => 'Sukarasa', 'province' => ['id' => '32', 'name' => 'Jawa Barat'], 'regency' => ['id' => '32.73', 'name' => 'Kota Bandung'], 'district' => ['id' => '32.73.01', 'name' => 'Sukasari']],
        ];
    }

    protected function fakeRegions(): void
    {
        $responses = [];
        foreach ($this->regionResponses() as $path => $data) {
            $responses[rtrim(config('services.emsifa.url'), '/').'/'.$path.'.json'] = Http::response(['data' => $data]);
        }
        Http::fake($responses);
    }
}
