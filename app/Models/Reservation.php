<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reservation extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['owner_hash', 'whatsapp'];

    protected function casts(): array
    {
        return ['whatsapp' => 'encrypted', 'expires_at' => 'immutable_datetime'];
    }
}
