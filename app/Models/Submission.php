<?php

namespace App\Models;

use App\Services\Registration;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class Submission extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['private_data', 'identity_id'];

    public function package(): Collection
    {
        $reservation = Reservation::findOrFail($this->reservation_id);
        $root = $reservation->parent_reservation_id ?? $reservation->id;
        $ids = Reservation::where('id', $root)->orWhere('parent_reservation_id', $root)->pluck('id');
        $members = self::whereIn('reservation_id', $ids)->orderByRaw('CASE WHEN reservation_id = ? THEN 0 ELSE 1 END', [$root])->get();
        if ($members->count() !== $ids->count()) {
            Registration::fail('Data paket pendaftaran belum lengkap. Hubungi panitia.');
        }

        return $members;
    }

    protected function casts(): array
    {
        return ['private_data' => 'encrypted:array', 'consented_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }
}
