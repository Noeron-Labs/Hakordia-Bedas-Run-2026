<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventSetting extends Model
{
    protected $guarded = [];

    public function committeeContacts(): array
    {
        return $this->contacts ?? ($this->contact
            ? [['name' => $this->contact, 'whatsapp' => $this->contact_whatsapp]]
            : []);
    }

    public function racePackInfoFor(Ticket $ticket): ?string
    {
        return Allocation::findOrFail($ticket->allocation_id)->lane === 'internal'
            ? $this->race_pack_invitation_info
            : $this->race_pack_info;
    }

    public function racePackCollectionFor(Ticket $ticket): ?string
    {
        $info = $this->racePackInfoFor($ticket);
        if (! $info) {
            return $info;
        }
        $lines = array_map('trim', preg_split('/\R+/u', trim($info)));
        if (count($lines) === 3 && preg_match('/^Pengambilan\s+Race\s*Pack(?:\s+Collection)?\s+(?:bagi\s+)?peserta\s+(?:umum|undangan)\s+dilaksanakan\s+pada:?$/iu', $lines[0])) {
            array_shift($lines);
        }
        $date = rtrim($lines[0], '.');
        if (count($lines) === 2 && preg_match('/^\d{1,2}(?:\s*[-–—]\s*\d{1,2})?\s+(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4}$/iu', $date)) {
            $location = rtrim(preg_replace('/^di\s+/iu', '', $lines[1]), '. ');

            return "Race pack collection akan dilaksanakan pada tanggal {$date} di {$location}.";
        }

        return $info;
    }

    protected function casts(): array
    {
        return ['reservation_minutes' => 'integer', 'public_institution_id' => 'integer', 'jersey_sizes' => 'array', 'faqs' => 'array', 'contacts' => 'array'];
    }
}
