<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\Audit;
use App\Models\EventSetting;
use App\Models\Identity;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Services\FormProtection;
use App\Services\Operations;
use App\Services\Registration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SubmissionController extends Controller
{
    public function receipt(Request $request, Registration $registration, string $id)
    {
        $submission = Submission::findOrFail($id);
        $registration->owned($submission->reservation_id, (string) $request->session()->get('registration_owner', ''));
        $members = $submission->package()->map(function ($member) use ($request, $registration) {
            $reservation = $registration->owned($member->reservation_id, (string) $request->session()->get('registration_owner', ''));
            $ticket = Ticket::where('reservation_id', $member->reservation_id)->where('status', 'valid')->first();

            return ['name' => $member->name, 'role' => $reservation->parent_reservation_id ? 'Pendamping' : 'Peserta utama', 'ticket_url' => $ticket ? '/tiket/'.$ticket->access_token : null, 'qr_url' => $ticket ? '/tiket/'.$ticket->access_token.'/qr' : null, 'bib' => $ticket?->displayBib()];
        });
        $ticket = Ticket::where('reservation_id', $submission->reservation_id)->first();

        return Inertia::render('Submission', ['submission' => [...$submission->only('id', 'status', 'created_at', 'rejection_reason'), 'cancelled' => $ticket?->status === 'cancelled'], 'ticket_url' => $ticket?->status === 'valid' ? '/tiket/'.$ticket->access_token : null, 'members' => $members]);
    }

    public function check(Request $request, Operations $operations)
    {
        $result = null;
        $racePackInfo = null;
        $grant = $request->session()->get('ticket_lookup');
        if (is_array($grant) && ($grant['expires_at'] ?? 0) > now()->timestamp) {
            $ticket = Ticket::where('identity_id', $grant['identity'])->first();
            $submission = Submission::where('identity_id', $grant['identity'])->first();
            if ($ticket) {
                $racePackInfo = EventSetting::findOrFail(1)->racePackCollectionFor($ticket);
                $ticketView = fn (Ticket $member) => ['ticket' => [...$operations->poster($member), 'batch' => $member->batchName(), 'status' => 'valid'], 'access' => $member->access_token, 'qr_code' => $member->qr_token];
                $result = $ticket->status === 'valid'
                    ? ['status' => 'valid', ...$ticketView($ticket)]
                    : ['status' => 'rejected', 'reason' => 'Tiket ini tidak berlaku. Hubungi panitia.'];
                if ($ticket->status === 'valid' && ($submission?->private_data['is_disabled'] ?? false) === true && ($submission?->private_data['has_companion'] ?? false) === true) {
                    $child = Reservation::where('parent_reservation_id', $ticket->reservation_id)->value('id');
                    $companion = $child ? Ticket::where('reservation_id', $child)->where('status', 'valid')->first() : null;
                    if ($companion) {
                        $result['companion'] = $ticketView($companion);
                    }
                }
            } elseif ($submission) {
                $result = ['status' => $submission->status, 'reason' => $submission->status === 'rejected' ? $submission->rejection_reason : null];
            }
        } else {
            $request->session()->forget('ticket_lookup');
        }

        return Inertia::render('CheckTicket', ['result' => $result, 'race_pack_info' => $racePackInfo, 'turnstile_key' => config('event.turnstile_site_key'), 'local_bypass' => app()->environment('local') && config('event.turnstile_local_bypass')]);
    }

    public function lookup(Request $request)
    {
        $request->session()->forget('ticket_lookup');
        $data = $request->validate(['nik' => ['required', 'string', 'regex:/^[0-9]{16}$/'], 'turnstile_token' => 'nullable|string|max:2048']);
        $hash = Registration::nikHash($data['nik']);
        $key = 'ticket-lookup:'.$hash;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['nik' => 'Terlalu banyak pencarian untuk NIK ini. Coba lagi beberapa menit.']);
        }
        RateLimiter::hit($key, 300);
        FormProtection::verify($request, 'ticket_lookup');
        $identity = Identity::where('nik_hmac', $hash)->first();
        if (! $identity || (! Ticket::where('identity_id', $identity->id)->exists() && ! Submission::where('identity_id', $identity->id)->exists())) {
            throw ValidationException::withMessages(['nik' => 'Pendaftaran belum ditemukan. Periksa kembali NIK yang dimasukkan.']);
        }
        $request->session()->put('ticket_lookup', ['identity' => $identity->id, 'expires_at' => now()->addMinutes(15)->timestamp]);

        return redirect('/cek-tiket');
    }

    private function reviewFilters(Request $request): array
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:150', 'status' => ['nullable', Rule::in(['pending', 'valid', 'rejected'])],
            'lane' => ['nullable', Rule::in(['public', 'internal'])], 'allocation' => 'nullable|integer|exists:allocations,id',
            'institution' => ['nullable', Rule::when($request->input('institution') === 'public', 'in:public', ['integer', 'exists:institutions,id'])],
            'sort' => ['nullable', Rule::in(['oldest', 'institution_asc', 'institution_desc'])],
        ]);

        return array_filter($data, fn ($value) => $value !== null && $value !== '') + ['status' => 'pending', 'sort' => 'oldest'];
    }

    private function reviewQuery(array $filters): Builder
    {
        $query = Submission::query()->join('reservations', 'reservations.id', '=', 'submissions.reservation_id')->join('allocations', 'allocations.id', '=', 'reservations.allocation_id')
            ->leftJoin('institutions', 'institutions.id', '=', 'reservations.institution_id')->whereNull('reservations.parent_reservation_id')
            ->when($filters['q'] ?? null, fn ($q, $value) => $q->where(fn ($names) => $names->where('submissions.name', 'ilike', '%'.$value.'%')->orWhereIn('reservations.id', Reservation::join('submissions as companion', 'companion.reservation_id', '=', 'reservations.id')->where('companion.name', 'ilike', '%'.$value.'%')->whereNotNull('reservations.parent_reservation_id')->select('reservations.parent_reservation_id'))))
            ->where('submissions.status', $filters['status'])
            ->when($filters['lane'] ?? null, fn ($q, $lane) => $q->where('allocations.lane', $lane))
            ->when($filters['allocation'] ?? null, fn ($q, $allocation) => $q->where('allocations.id', $allocation));
        if (($filters['institution'] ?? null) === 'public') {
            $query->where('allocations.lane', 'public');
        } elseif ($filters['institution'] ?? null) {
            $query->where('reservations.institution_id', $filters['institution']);
        }

        return $query;
    }

    public function index(Request $request)
    {
        $filters = $this->reviewFilters($request);
        $institution = "COALESCE(reservations.institution_name, institutions.name, CASE WHEN allocations.lane = 'public' THEN 'Umum/Perorangan' ELSE 'Instansi tidak tersedia' END)";

        return Inertia::render('ReviewSubmissions', [
            'submissions' => function () use ($filters, $institution) {
                $query = $this->reviewQuery($filters);
                if ($filters['sort'] !== 'oldest') {
                    $query->orderByRaw('LOWER('.$institution.') '.($filters['sort'] === 'institution_desc' ? 'DESC' : 'ASC'));
                }

                return $query->orderBy('submissions.created_at')->orderBy('submissions.id')->paginate(25, [
                    'submissions.id', 'submissions.name', 'submissions.status', 'submissions.created_at', DB::raw($institution.' AS institution_name'), 'allocations.lane', 'reservations.allocation_id',
                    DB::raw('(SELECT count(*) + 1 FROM reservations children WHERE children.parent_reservation_id = reservations.id) AS participant_count'),
                ])->appends($filters);
            },
            'filters' => $filters,
            'selected_institution' => fn () => ($filters['institution'] ?? null) === 'public' ? ['id' => 'public', 'name' => 'Umum/Perorangan', 'active' => true] : (isset($filters['institution']) ? Institution::find($filters['institution'])?->only(['id', 'name', 'active']) : null),
            'allocations' => fn () => Allocation::join('batches', 'batches.id', '=', 'allocations.batch_id')->join('activities', 'activities.id', '=', 'allocations.activity_id')->get(['allocations.id', 'batches.name as batch', 'activities.name as activity', 'allocations.lane']),
        ]);
    }

    private function detailData(Request $request, string $id): array
    {
        $submission = Submission::findOrFail($id);
        Audit::create(['user_id' => $request->user()->id, 'action' => 'submission.viewed', 'subject' => $id]);
        $members = $submission->package()->map(function ($member) {
            $reservation = Reservation::findOrFail($member->reservation_id);
            $allocation = Allocation::join('batches', 'batches.id', '=', 'allocations.batch_id')->join('activities', 'activities.id', '=', 'allocations.activity_id')
                ->where('allocations.id', $reservation->allocation_id)->firstOrFail(['allocations.lane', 'batches.name as batch', 'activities.name as activity']);
            $institution = $reservation->institution_name ?? ($reservation->institution_id ? Institution::find($reservation->institution_id)?->name : null) ?? ($allocation->lane === 'public' ? 'Umum/Perorangan' : null);

            return [...$member->only('id', 'name', 'consented_at', 'consent_version'), 'role' => $reservation->parent_reservation_id ? 'Pendamping' : 'Peserta utama', 'guardian_consent_url' => isset($member->private_data['guardian_document']) ? '/admin/validasi/'.$member->id.'/surat-wali' : null, 'answers' => [...collect($member->private_data)->except('guardian_document')->all(), 'nik' => Identity::findOrFail($member->identity_id)->nik, 'whatsapp' => $reservation->whatsapp, 'institution_name' => $institution, 'lane' => $allocation->lane === 'public' ? 'Umum' : 'Undangan', 'batch' => $allocation->batch, 'activity' => $allocation->activity]];
        });
        $current = $members->firstWhere('id', $id);

        return [...$submission->only('id', 'name', 'status', 'created_at', 'rejection_reason', 'consented_at', 'consent_version', 'reviewed_at'), 'answers' => $current['answers'], 'members' => $members];
    }

    public function detail(Request $request, string $id)
    {
        return response()->json($this->detailData($request, $id));
    }

    public function detailPage(Request $request, string $id)
    {
        $filters = $this->reviewFilters($request);
        $context = $request->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $data = $this->detailData($request, $id);
        $fields = ['name', 'birth_date', 'gender', 'emergency_contact', 'province', 'regency', 'district', 'village', 'address', 'jersey_size', 'blood_type', 'medical_history', 'is_disabled', 'has_companion', 'consent', 'name_initial_confirmed', 'nik', 'whatsapp', 'institution_name', 'lane', 'batch', 'activity'];
        $data['members'] = $data['members']->map(fn ($member) => [...$member, 'answers' => collect($member['answers'])->only($fields)->all()]);
        unset($data['answers']);
        $query = http_build_query([...$filters, 'page' => $context['page'] ?? 1]);

        return Inertia::render('ReviewDetail', ['submission' => $data, 'back_url' => '/admin/validasi?'.$query, 'decision_url' => '/admin/validasi/'.$id.'?'.$query]);
    }

    public function guardianConsent(Request $request, string $id)
    {
        $submission = Submission::findOrFail($id);
        $document = $submission->private_data['guardian_document'] ?? null;
        abort_unless($document && Storage::disk('local')->exists($document['path']), 404);
        $content = Crypt::decryptString(Storage::disk('local')->get($document['path']));
        Audit::create(['user_id' => $request->user()->id, 'action' => 'guardian_consent.downloaded', 'subject' => $id]);

        return response($content)->withHeaders([
            'Content-Type' => $document['mime'],
            'Content-Disposition' => 'attachment; filename="surat-persetujuan-wali.'.$document['extension'].'"',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function decide(Request $request, Registration $registration, string $id)
    {
        $filters = $this->reviewFilters($request);
        $context = $request->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $data = $request->validate(['decision' => ['required', Rule::in(['valid', 'rejected'])], 'reason' => 'required_if:decision,rejected|nullable|string|max:1000']);
        if ($data['decision'] === 'valid') {
            $registration->approve($id, $request->user());
        } else {
            $registration->reject($id, $request->user(), $data['reason']);
        }

        $target = '/admin/validasi';
        if (array_intersect(array_keys($request->query()), ['q', 'status', 'lane', 'allocation', 'institution', 'sort', 'page'])) {
            $last = max(1, (int) ceil($this->reviewQuery($filters)->count() / 25));
            $target .= '?'.http_build_query([...$filters, 'page' => min((int) ($context['page'] ?? 1), $last)]);
        }

        return redirect($target)->with('message', $data['decision'] === 'valid' ? 'Pendaftaran valid. Tiket telah diterbitkan.' : 'Pendaftaran ditolak. Kuota telah dilepas.');
    }
}
