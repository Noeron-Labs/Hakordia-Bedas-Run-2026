<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Allocation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['quota' => 'integer', 'manual_slots' => 'integer'];
    }
}
