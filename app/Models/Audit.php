<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Audit extends Model
{
    protected $guarded = [];

    protected $hidden = ['private_data'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['private_data' => 'encrypted:array'];
    }
}
