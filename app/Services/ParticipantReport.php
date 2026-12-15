<?php

namespace App\Services;

use App\Models\Identity;
use App\Models\Pickup;
use App\Models\Reservation;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ParticipantReport
{
    public const STATUSES = [
        'validation' => ['pending' => 'Menunggu', 'valid' => 'Valid', 'rejected' => 'Ditolak', 'legacy' => 'Tiket lama'],
        'ticket' => ['valid' => 'Berlaku', 'cancelled' => 'Tidak berlaku', 'unissued' => 'Belum terbit'],
        'pickup' => ['collected' => 'Sudah diambil', 'not_collected' => 'Belum diambil', 'unissued' => 'Belum ada tiket'],
        'booth' => ['none' => 'Belum tercatat', 'queued' => 'Mengantre', 'showing' => 'Sedang ditampilkan', 'done' => 'Selesai ditampilkan', 'removed' => 'Dikeluarkan dari antrean'],
    ];

    public function filters(Request $request): array
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:150', 'institution' => ['nullable', Rule::when($request->input('institution') === 'public', 'in:public', ['integer', 'exists:institutions,id'])],
            'lane' => ['nullable', Rule::in(['public', 'internal'])], 'batch' => 'nullable|integer', 'activity' => 'nullable|integer',
            'validation' => ['nullable', Rule::in(array_keys(self::STATUSES['validation']))],
            'pickup' => ['nullable', Rule::in(array_keys(self::STATUSES['pickup']))],
            'cancellation' => ['nullable', Rule::in(['not_cancelled', 'cancelled'])],
        ]);

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    public function query(array $filters = []): Builder
    {
        $booth = DB::table('booth_entries')->selectRaw('DISTINCT ON (ticket_id) ticket_id, booth_id, status, created_at, updated_at')
            ->orderBy('ticket_id')->orderByRaw("CASE status WHEN 'showing' THEN 0 WHEN 'queued' THEN 1 WHEN 'done' THEN 2 ELSE 3 END")
            ->orderByDesc('sequence');
        $correction = DB::table('audits')->where('action', 'race_pack.corrected')
            ->selectRaw('DISTINCT ON (subject) subject, reason, created_at, user_id')->orderBy('subject')->orderByDesc('id');
        $base = DB::table('reservations as r')
            ->leftJoin('submissions as s', 's.reservation_id', '=', 'r.id')
            ->leftJoin('tickets as t', 't.reservation_id', '=', 'r.id')
            ->join('allocations as a', 'a.id', '=', 'r.allocation_id')->join('batches as b', 'b.id', '=', 'a.batch_id')
            ->join('activities as activity', 'activity.id', '=', 'a.activity_id')->join('participant_types as type', 'type.id', '=', 'a.participant_type_id')
            ->leftJoin('institutions as i', 'i.id', '=', 'r.institution_id')->leftJoin('identities as identity', 'identity.id', '=', 'r.identity_id')
            ->leftJoin('bib_numbers as number', 'number.reservation_id', '=', 'r.id')->leftJoin('users as reviewer', 'reviewer.id', '=', 's.reviewed_by')
            ->leftJoin('reservations as partner', fn ($join) => $join->on('partner.id', '=', 'r.parent_reservation_id')->orOn('partner.parent_reservation_id', '=', 'r.id'))
            ->leftJoin('submissions as partner_submission', 'partner_submission.reservation_id', '=', 'partner.id')
            ->leftJoin('tickets as partner_ticket', 'partner_ticket.reservation_id', '=', 'partner.id')
            ->leftJoin('pickups as pickup', 'pickup.ticket_id', '=', 't.id')->leftJoin('users as staff', 'staff.id', '=', 'pickup.user_id')
            ->leftJoinSub($correction, 'correction', fn ($join) => $join->on('correction.subject', '=', DB::raw('t.id::text')))
            ->leftJoin('users as corrector', 'corrector.id', '=', 'correction.user_id')
            ->leftJoinSub($booth, 'entry', 'entry.ticket_id', '=', 't.id')->leftJoin('booths as booth', 'booth.id', '=', 'entry.booth_id')
            ->where(fn ($q) => $q->whereNotNull('s.id')->orWhereNotNull('t.id'))
            ->selectRaw("COALESCE(t.id, s.id) AS id, r.id AS reservation_id, s.id AS submission_id, t.id AS ticket_id,
                COALESCE(t.name, s.name) AS name, COALESCE(t.institution_name, r.institution_name, i.name, 'Instansi tidak tersedia') AS institution_name,
                r.institution_id, r.allocation_id, a.batch_id, a.activity_id, a.participant_type_id, a.lane, b.name AS batch, activity.name AS activity,
                type.name AS participant_type, COALESCE(t.bib, number.bib) AS base_bib, t.bib_code, r.bib_lane, number.number AS bib_number, number.invitation_id AS special_bib,
                COALESCE(s.status, 'legacy') AS validation_code, COALESCE(t.status, 'unissued') AS ticket_code,
                CASE WHEN r.parent_reservation_id IS NULL THEN 'primary' ELSE 'companion' END AS role_code,
                COALESCE(partner_ticket.name, partner_submission.name) AS partner_name, partner_ticket.bib AS partner_base_bib, partner_ticket.bib_code AS partner_bib_code,
                COALESCE(t.private_data, s.private_data) AS answers_cipher, identity.nik AS nik_cipher, r.whatsapp AS whatsapp_cipher, t.jersey_size,
                COALESCE(s.created_at, t.created_at) AS submitted_at, s.reviewed_at, reviewer.name AS reviewed_by, s.rejection_reason, t.created_at AS issued_at,
                COALESCE(s.consented_at, t.consented_at) AS consented_at, COALESCE(s.consent_version, t.consent_version) AS consent_version,
                CASE WHEN t.id IS NULL THEN 'unissued' WHEN pickup.id IS NOT NULL AND pickup.revoked_at IS NULL THEN 'collected' ELSE 'not_collected' END AS pickup_code,
                pickup.collection_method AS pickup_method_code, pickup.representative_data AS pickup_representative_cipher, pickup.staff_note AS pickup_note_cipher,
                pickup.collected_at AS pickup_at, staff.name AS pickup_staff, pickup.revoked_at AS pickup_revoked_at,
                correction.reason AS correction_reason, correction.created_at AS corrected_at, corrector.name AS corrected_by,
                COALESCE(entry.status, 'none') AS booth_code, booth.name AS booth_name, entry.created_at AS booth_queued_at, entry.updated_at AS booth_updated_at");
        $query = DB::query()->fromSub($base, 'participants');
        $searchCode = isset($filters['q']) && preg_match('/^[MF][125](?:\s|$)/i', $filters['q']);
        if ($filters['q'] ?? null) {
            $query->where(function ($q) use ($filters, $searchCode) {
                $q->where('name', 'ilike', '%'.$filters['q'].'%')->orWhereRaw("concat_ws(' ', bib_code, base_bib) ilike ?", ['%'.$filters['q'].'%']);
                if ($searchCode) {
                    $number = trim(substr($filters['q'], 2));
                    $q->orWhere(fn ($pending) => $pending->whereNull('ticket_id')->where('base_bib', 'ilike', '%'.$number.'%'));
                }
            });
        }
        if (($filters['institution'] ?? null) === 'public') {
            $query->where('lane', 'public');
        } elseif ($filters['institution'] ?? null) {
            $query->where('institution_id', $filters['institution']);
        }
        foreach (['lane' => 'lane', 'batch' => 'batch_id', 'activity' => 'activity_id', 'validation' => 'validation_code', 'pickup' => 'pickup_code'] as $key => $column) {
            if ($filters[$key] ?? null) {
                $query->where($column, $filters[$key]);
            }
        }
        if (($filters['cancellation'] ?? null) === 'cancelled') {
            $query->where('ticket_code', 'cancelled');
        } elseif (($filters['cancellation'] ?? null) === 'not_cancelled') {
            $query->where('ticket_code', '!=', 'cancelled');
        }
        if ($searchCode) {
            $ids = (clone $query)->get(['id', 'answers_cipher', 'jersey_size', 'ticket_id', 'bib_code', 'activity_id', 'base_bib', 'name'])->filter(function ($row) use ($filters) {
                $answers = $this->answers($row);
                $code = $row->ticket_id ? $row->bib_code : BibNumbers::participantCode($answers['gender'] ?? null, (int) $row->activity_id);

                return str_contains(mb_strtolower(trim(($code ?? '').' '.($row->base_bib ?? ''))), mb_strtolower($filters['q'])) || str_contains(mb_strtolower($row->name), mb_strtolower($filters['q']));
            })->pluck('id');
            $query->whereIn('id', $ids);
        }

        return $query->orderByRaw('base_bib ASC NULLS LAST')->orderBy('name')->orderBy('reservation_id');
    }

    public function answers(object $row): array
    {
        return (new Ticket)->setRawAttributes(['private_data' => $row->answers_cipher])->private_data ?? [];
    }

    public function row(object $record, bool $private = false): array
    {
        $answers = $this->answers($record);
        $nik = (new Identity)->setRawAttributes(['nik' => $record->nik_cipher])->nik;
        $code = $record->ticket_id ? $record->bib_code : BibNumbers::participantCode($answers['gender'] ?? null, (int) $record->activity_id);
        $bib = $record->base_bib ? trim(($code ? $code.' ' : '').$record->base_bib) : null;
        $digits = $record->bib_lane ? 4 : 3;
        $receiver = (new Pickup)->setRawAttributes(['collection_method' => $record->pickup_method_code, 'representative_data' => $record->pickup_representative_cipher, 'staff_note' => $record->pickup_note_cipher])->receiver($record->name, $private);
        $data = [
            'id' => $record->id, 'name' => $record->name, 'bib' => $bib,
            'submission_id' => $record->submission_id, 'submitted_at' => $record->submitted_at,
            'lane' => $record->lane === 'internal' ? 'Undangan' : 'Umum', 'batch' => $record->batch, 'activity' => $record->activity,
            'participant_type' => $record->participant_type, 'institution_name' => $record->institution_name,
            'gender' => $answers['gender'] ?? null, 'nik_masked' => $nik ? str_repeat('*', max(0, strlen($nik) - 4)).substr($nik, -4) : null,
            'bib_prefix' => $record->base_bib ? substr($record->base_bib, 0, -$digits) : null,
            'bib_number' => $record->base_bib ? substr($record->base_bib, -$digits) : null,
            'bib_method' => ! $record->base_bib ? null : ($record->bib_lane ? ($record->special_bib ? 'Khusus' : 'Otomatis') : 'Penomoran lama'),
            'bib_state' => $record->ticket_id ? 'Terbit' : ($bib ? 'Dipesan' : 'Belum terbit'),
            'jersey_size' => $record->jersey_size ?? $answers['jersey_size'] ?? null,
            'role' => $record->role_code === 'companion' ? 'Pendamping' : 'Peserta utama',
            'partner_name' => $record->partner_name,
            'partner_bib' => $record->partner_base_bib ? trim(($record->partner_bib_code ?? '').' '.$record->partner_base_bib) : null,
            'validation_status' => self::STATUSES['validation'][$record->validation_code],
            'reviewed_at' => $record->reviewed_at, 'reviewed_by' => $record->reviewed_by, 'rejection_reason' => $record->rejection_reason,
            'ticket_id' => $record->ticket_id, 'ticket_status' => self::STATUSES['ticket'][$record->ticket_code] ?? 'Tidak berlaku', 'issued_at' => $record->issued_at,
            'pickup_method' => $record->pickup_at ? $receiver['method_label'] : 'Belum ada pengambilan',
            'pickup_representative_name' => $record->pickup_method_code === 'representative' ? $receiver['receiver_name'] : null,
            'pickup_receiver_name' => $receiver['receiver_name'], 'pickup_note' => $receiver['note'],
            'pickup_status' => self::STATUSES['pickup'][$record->pickup_code], 'pickup_at' => $record->pickup_at, 'pickup_staff' => $record->pickup_staff,
            'pickup_revoked_at' => $record->pickup_revoked_at, 'correction_reason' => $record->correction_reason, 'corrected_at' => $record->corrected_at, 'corrected_by' => $record->corrected_by,
            'booth_status' => self::STATUSES['booth'][$record->booth_code], 'booth_name' => $record->booth_name,
            'booth_queued_at' => $record->booth_queued_at, 'booth_updated_at' => $record->booth_updated_at,
            'consented_at' => $record->consented_at, 'consent_version' => $record->consent_version,
        ];
        if ($private) {
            $data += ['pickup_representative_whatsapp' => $receiver['representative_whatsapp'], 'nik' => $nik, 'whatsapp' => (new Reservation)->setRawAttributes(['whatsapp' => $record->whatsapp_cipher])->whatsapp];
            foreach (['birth_date', 'emergency_contact', 'province', 'regency', 'district', 'village', 'address', 'blood_type'] as $key) {
                $data[$key] = $answers[$key] ?? null;
            }
        }
        foreach ($data as $key => $value) {
            if ($value && str_ends_with($key, '_at')) {
                $data[$key] = CarbonImmutable::parse($value)->toIso8601String();
            }
        }

        return $data;
    }
}
