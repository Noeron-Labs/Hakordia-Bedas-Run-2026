<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventSetting extends Model
{
    protected $guarded = [];

    public function racePackInfoFor(Ticket $ticket): ?string
    {
        return Allocation::findOrFail($ticket->allocation_id)->lane === 'internal'
            ? $this->race_pack_invitation_info
            : $this->race_pack_info;
    }

    protected function casts(): array
    {
        return ['reservation_minutes' => 'integer', 'public_institution_id' => 'integer', 'jersey_sizes' => 'array', 'faqs' => 'array'];
    }
}
