<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['private_data', 'access_token', 'qr_token', 'qr_hash', 'access_hash', 'identity_id'];

    public function displayBib(): string
    {
        return $this->bib_code ? $this->bib_code.' '.$this->bib : $this->bib;
    }

    public function batchName(): string
    {
        return Batch::findOrFail(Allocation::findOrFail($this->allocation_id)->batch_id)->name;
    }

    public function package(): Builder
    {
        $reservation = Reservation::findOrFail($this->reservation_id);
        $root = $reservation->parent_reservation_id ?? $reservation->id;

        return self::whereIn('reservation_id', Reservation::where('id', $root)->orWhere('parent_reservation_id', $root)->select('id'));
    }

    protected function casts(): array
    {
        return ['private_data' => 'encrypted:array', 'qr_token' => 'encrypted', 'access_token' => 'encrypted', 'consented_at' => 'immutable_datetime'];
    }
}
