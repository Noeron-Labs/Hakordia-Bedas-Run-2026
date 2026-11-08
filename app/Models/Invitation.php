<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class Invitation extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash', 'token', 'draft_data', 'draft_identity_id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'expires_at' => 'immutable_datetime', 'token' => 'encrypted', 'draft_data' => 'encrypted:array'];
    }

    public function counts(CarbonImmutable $now): array
    {
        $issued = Ticket::where('status', 'valid')->whereIn('reservation_id', Reservation::where('invitation_id', $this->id)->select('id'))->count();
        $held = Reservation::where('invitation_id', $this->id)->where('status', 'held')->where('expires_at', '>', $now)->count();

        $pending = Reservation::where('invitation_id', $this->id)->where('status', 'submitted')->count();

        return ['issued' => $issued, 'held' => $held, 'pending' => $pending, 'available' => $this->getRawOriginal('draft_data') !== null && Reservation::where('invitation_id', $this->id)->whereIn('status', ['rejected', 'converted'])->exists() ? 0 : max(0, $this->max_uses - $issued - $held - $pending)];
    }
}
