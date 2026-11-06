<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Identity extends Model
{
    protected $guarded = [];

    protected $hidden = ['nik', 'nik_hmac'];

    protected function casts(): array
    {
        return ['nik' => 'encrypted'];
    }
}
