<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Institution extends Model
{
    protected $guarded = [];

    protected $hidden = ['name_key'];

    public static function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    public static function nameKey(string $name): string
    {
        return mb_strtolower(self::cleanName($name), 'UTF-8');
    }

    protected static function booted(): void
    {
        static::saving(function (Institution $institution) {
            if ($institution->isDirty('name')) {
                $institution->name = self::cleanName($institution->name);
                $institution->name_key = self::nameKey($institution->name);
            }
        });
    }

    public static function chosen(mixed $id, bool $bound = false): self
    {
        $institution = $id ? self::where('active', true)->when(! $bound, fn ($q) => $q->whereNotNull('name_key'))->find($id) : null;
        if (! $institution) {
            throw ValidationException::withMessages(['institution_id' => 'Pilih instansi aktif dari daftar. Jika belum tersedia, hubungi panitia.']);
        }

        return $institution;
    }

    // Admin boleh mempertahankan tujuan lama saat hanya memperbarui batas/status Undangan.
    public static function target(array $data, ?Invitation $existing, bool $required): array
    {
        $id = $data['institution_id'] ?? null;
        $oldName = $data['institution_name'] ?? null;
        if (! array_key_exists('institution_id', $data) && $existing && $oldName === $existing->institution_name) {
            $id = $existing->institution_id;
        }
        if ($existing && (string) $id === (string) $existing->institution_id && $oldName === $existing->institution_name) {
            return $existing->only('institution_id', 'institution_name');
        }
        if (! $id && ! $required && ! $oldName) {
            return ['institution_id' => null, 'institution_name' => null];
        }
        $institution = self::chosen($id);

        return ['institution_id' => $institution->id, 'institution_name' => $institution->name];
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_bib' => 'integer'];
    }
}
