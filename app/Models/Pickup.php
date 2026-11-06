<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pickup extends Model
{
    protected $guarded = [];

    protected $hidden = ['representative_data', 'staff_note'];

    public function receiver(string $participant, bool $includeContact = false): array
    {
        $data = $this->representative_data ?? [];

        return [
            'method' => $this->collection_method ?? 'unknown',
            'method_label' => match ($this->collection_method) {
                'self' => 'Diambil sendiri',
                'representative' => 'Diwakilkan',
                default => 'Metode belum tercatat',
            },
            'receiver_name' => $this->collection_method === 'self' ? $participant : ($data['name'] ?? null),
            'note' => $this->staff_note ?? $data['note'] ?? null,
            ...($includeContact ? ['representative_whatsapp' => $data['whatsapp'] ?? null] : []),
        ];
    }

    protected function casts(): array
    {
        return ['collected_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'representative_data' => 'encrypted:array', 'staff_note' => 'encrypted'];
    }
}
