<?php

namespace App\Services;

use App\Models\EventSetting;
use App\Models\Pickup;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RacePackReport
{
    public function filters(Request $request): array
    {
        return array_filter($request->validate([
            'lane' => ['nullable', Rule::in(['public', 'internal'])],
            'batch' => 'nullable|integer|exists:batches,id',
            'activity' => 'nullable|integer|exists:activities,id',
            'q' => 'nullable|string|max:150',
            'pickup' => ['nullable', Rule::in(['collected', 'not_collected'])],
            'method' => ['nullable', Rule::in(['self', 'representative', 'unknown'])],
            'staff' => ['nullable', Rule::when($request->input('staff') === 'me', 'in:me', ['integer', 'exists:users,id'])],
        ]), fn ($value) => $value !== null && $value !== '');
    }

    public function query(array $filters = []): Builder
    {
        $query = DB::table('tickets as t')->where('t.status', 'valid')
            ->join('allocations as a', 'a.id', '=', 't.allocation_id')
            ->leftJoin('pickups as p', fn ($join) => $join->on('p.ticket_id', '=', 't.id')->whereNull('p.revoked_at'));
        foreach (['lane' => 'a.lane', 'batch' => 'a.batch_id', 'activity' => 'a.activity_id'] as $key => $column) {
            if ($filters[$key] ?? null) {
                $query->where($column, $filters[$key]);
            }
        }

        return $query;
    }

    public function summary(array $filters): array
    {
        $now = Registration::time();
        $today = $now->setTimezone('Asia/Jakarta')->startOfDay();
        $rows = $this->query($filters)->select('a.lane', 't.jersey_size')
            ->selectRaw('COUNT(*) AS total, COUNT(p.id) AS collected, COUNT(CASE WHEN p.collected_at >= ? AND p.collected_at < ? THEN 1 END) AS today', [$today->utc()->toIso8601String(), $today->addDay()->utc()->toIso8601String()])
            ->groupBy('a.lane', 't.jersey_size')->get();
        $sizes = collect(EventSetting::findOrFail(1)->jersey_sizes ?? [])->merge($rows->pluck('jersey_size'))->unique()->values();
        $jerseys = fn ($records) => $sizes->map(function ($size) use ($records) {
            $matching = $records->where('jersey_size', $size);
            $total = (int) $matching->sum('total');
            $collected = (int) $matching->sum('collected');

            return ['size' => $size, 'total' => $total, 'collected' => $collected, 'remaining' => $total - $collected];
        });
        $groups = collect(['public' => 'Umum', 'internal' => 'Undangan'])
            ->filter(fn ($label, $lane) => ! isset($filters['lane']) || $filters['lane'] === $lane)
            ->map(function ($label, $lane) use ($rows, $jerseys) {
                $records = $rows->where('lane', $lane);

                return ['lane' => $lane, 'label' => $label, 'total' => (int) $records->sum('total'), 'jerseys' => $jerseys($records)];
            })->values();
        $total = (int) $rows->sum('total');
        $collected = (int) $rows->sum('collected');

        return ['total' => $total, 'collected' => $collected, 'remaining' => $total - $collected, 'today' => (int) $rows->sum('today'), 'jerseys' => $jerseys($rows), 'jersey_groups' => $groups, 'updated_at' => $now->toIso8601String()];
    }

    public function participants(array $filters, int $user): Builder
    {
        $query = $this->query($filters)
            ->join('reservations as r', 'r.id', '=', 't.reservation_id')
            ->join('batches as b', 'b.id', '=', 'a.batch_id')
            ->join('activities as activity', 'activity.id', '=', 'a.activity_id')
            ->leftJoin('institutions as i', 'i.id', '=', 't.institution_id')
            ->leftJoin('users as staff', 'staff.id', '=', 'p.user_id')
            ->select('t.id', 't.name', 't.bib', 't.bib_code', 't.jersey_size', 'a.lane', 'b.name as batch', 'activity.name as activity',
                'p.collected_at', 'p.collection_method', 'p.representative_data as representative_cipher', 'staff.name as staff')
            ->selectRaw("COALESCE(t.institution_name, r.institution_name, i.name, 'Instansi tidak tersedia') AS institution_name");
        if ($filters['q'] ?? null) {
            $query->where(fn ($q) => $q->where('t.name', 'ilike', '%'.$filters['q'].'%')->orWhereRaw("concat_ws(' ', t.bib_code, t.bib) ilike ?", ['%'.$filters['q'].'%']));
        }
        if (($filters['pickup'] ?? null) === 'collected') {
            $query->whereNotNull('p.id');
        } elseif (($filters['pickup'] ?? null) === 'not_collected') {
            $query->whereNull('p.id');
        }
        if (($filters['method'] ?? null) === 'unknown') {
            $query->whereNotNull('p.id')->whereNull('p.collection_method');
        } elseif ($filters['method'] ?? null) {
            $query->where('p.collection_method', $filters['method']);
        }
        if ($filters['staff'] ?? null) {
            $query->where('p.user_id', $filters['staff'] === 'me' ? $user : $filters['staff']);
        }

        return $query->orderByRaw('p.collected_at DESC NULLS LAST')->orderBy('t.name')->orderBy('t.id');
    }

    public function row(object $record, bool $detail = false): array
    {
        $receiver = $record->collected_at ? (new Pickup)->setRawAttributes([
            'collection_method' => $record->collection_method, 'representative_data' => $record->representative_cipher,
            'staff_note' => $detail ? $record->note_cipher : null,
        ])->receiver($record->name, $detail) : null;

        return [
            'id' => $record->id, 'name' => $record->name, 'bib' => trim(($record->bib_code ?? '').' '.$record->bib),
            'jersey_size' => $record->jersey_size, 'lane' => $record->lane === 'public' ? 'Umum' : 'Undangan',
            'batch' => $record->batch, 'activity' => $record->activity, 'institution_name' => $record->institution_name,
            'collected_at' => $record->collected_at, 'staff' => $record->staff,
            'method_label' => $receiver['method_label'] ?? 'Belum diambil', 'receiver_name' => $receiver['receiver_name'] ?? null,
            ...($detail ? ['note' => $receiver['note'] ?? null, 'representative_whatsapp' => $receiver['representative_whatsapp'] ?? null] : []),
        ];
    }
}
