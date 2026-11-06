<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParticipantType extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['activity_ids' => 'array', 'active' => 'boolean'];
    }
}
