<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booth extends Model
{
    protected $guarded = [];

    protected $hidden = ['display_token', 'display_hash'];

    protected function casts(): array
    {
        return ['display_token' => 'encrypted'];
    }
}
