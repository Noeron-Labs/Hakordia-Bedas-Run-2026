<?php

namespace App\Http\Controllers;

use App\Services\Regions;
use Illuminate\Validation\ValidationException;

class RegionController extends Controller
{
    public function index(Regions $regions, string $level, ?string $parent = null)
    {
        $patterns = ['provinces' => null, 'regencies' => '/^[0-9]{2}$/', 'districts' => '/^[0-9]{2}\.[0-9]{2}$/', 'villages' => '/^[0-9]{2}\.[0-9]{2}\.[0-9]{2}$/'];
        abort_unless(array_key_exists($level, $patterns), 404);
        abort_unless($level === 'provinces' ? $parent === null : ($parent !== null && preg_match($patterns[$level], $parent)), 404);
        try {
            $data = $regions->data($level.($parent ? '/'.$parent : ''));
            abort_unless(array_is_list($data), 502);

            return response()->json(['data' => array_map(fn ($row) => ['id' => (string) $row['id'], 'name' => $row['name']], $data)]);
        } catch (ValidationException $exception) {
            return response()->json(['message' => 'Daftar wilayah belum dapat dimuat. Silakan coba lagi.'], 503);
        }
    }
}
