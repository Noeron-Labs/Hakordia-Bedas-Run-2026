<?php

namespace App\Http\Controllers;

use App\Exports\ParticipantsExport;
use App\Models\Activity;
use App\Models\Allocation;
use App\Models\Audit;
use App\Models\Batch;
use App\Models\Booth;
use App\Models\EventSetting;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\ParticipantType;
use App\Models\Pickup;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ParticipantName;
use App\Services\ParticipantReport;
use App\Services\Registration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AdminController extends Controller
{
    private const MODELS = ['institutions' => Institution::class, 'batches' => Batch::class, 'allocations' => Allocation::class, 'participant_types' => ParticipantType::class, 'users' => User::class, 'booths' => Booth::class];

    public function panel(Request $r, Registration $service)
    {
        if ($r->user()->role !== 'admin') {
            return redirect($r->user()->role === 'race_pack' ? '/petugas/race-pack/dashboard' : '/petugas/booth');
        }
        $section = $r->route('section', 'summary');
        $pages = config('admin.pages');
        abort_unless(isset($pages[$section]), 404);
        if ($section === 'logs') {
            return Inertia::render('SystemLogs', [
                'logs' => Audit::query()->leftJoin('users', 'users.id', '=', 'audits.user_id')
                    ->orderByDesc('audits.id')->select('audits.id', 'audits.action', 'audits.subject', 'audits.reason', 'audits.created_at', 'users.name as actor')
                    ->paginate(50)->onEachSide(1),
            ]);
        }
        $now = Registration::time();
        $settings = EventSetting::findOrFail(1);
        $batches = Batch::orderByDesc('id')->get();
        $batchStatuses = $batches->pluck('status', 'id');
        $allocations = Allocation::all()->map(fn ($a) => [...$a->toArray(), ...$service->counts($a, $now)]);

        return Inertia::render('Admin', [
            'name_policy' => ParticipantName::policy(),
            'section' => $section, 'page_title' => $pages[$section]['label'],
            'bib_series' => DB::table('bib_series')->get()->map(fn ($s) => [...(array) $s, 'locked' => DB::table('bib_numbers')->where('lane', $s->lane)->exists() || Reservation::where('bib_lane', $s->lane)->exists()]),
            'drafts' => $section === 'drafts' ? Invitation::whereNotNull('draft_data')->orderByDesc('id')->get()->map(fn ($d) => [...$d->only('id', 'name', 'batch_id', 'allocation_id', 'institution_id', 'institution_name', 'active', 'expires_at'), 'expired' => $d->expires_at <= $now || $batchStatuses->get($d->batch_id) === 'closed', 'bib' => DB::table('bib_numbers')->where('invitation_id', $d->id)->value('bib'), 'used' => Reservation::where('invitation_id', $d->id)->exists(), 'rejected' => Reservation::where('invitation_id', $d->id)->where('status', 'rejected')->exists(), ...$d->counts($now)]) : [],
            'settings' => [...$settings->toArray(), 'contacts' => $settings->committeeContacts()], 'institutions' => ($section === 'institutions' ? Institution::whereNotNull('prefix')->orderBy('name')->get() : ($section === 'invites' ? Institution::whereIn('id', Invitation::whereNotNull('institution_id')->select('institution_id'))->get(['id', 'name']) : collect()))->map(fn ($i) => [...$i->toArray(), 'held' => Reservation::where('institution_id', $i->id)->where('status', 'held')->where('expires_at', '>', $now)->count()]),
            'activities' => Activity::all(), 'participant_types' => ParticipantType::all(), 'batches' => $batches,
            'allocations' => $allocations,
            'users' => $section === 'users' ? User::orderBy('name')->get(['id', 'name', 'email', 'role', 'active']) : [],
            'booths' => $section === 'booths' ? Booth::all()->map(fn ($b) => [...$b->only('id', 'name'), 'display_url' => url('/display/'.$b->display_token)]) : [],
            'summary' => $section === 'summary' ? function () use ($allocations, $settings, $now) {
                $jerseys = Ticket::where('status', 'valid')->selectRaw('jersey_size, COUNT(*) AS total')->groupBy('jersey_size')->pluck('total', 'jersey_size');

                return [
                    'tickets' => (int) $allocations->sum('issued'), 'valid_tickets' => (int) $jerseys->sum(),
                    'pending' => (int) $allocations->sum('pending'), 'held' => (int) $allocations->sum('held'), 'allocated' => (int) $allocations->sum('quota'),
                    'picked_up' => Pickup::whereNull('revoked_at')->whereIn('ticket_id', Ticket::where('status', 'valid')->select('id'))->count(),
                    'jerseys' => collect($settings->jersey_sizes)->merge($jerseys->keys())->unique()->values()->map(fn ($size) => ['size' => $size, 'count' => (int) $jerseys->get($size, 0)]),
                    'updated_at' => $now->toIso8601String(),
                ];
            } : null,
            'invitations' => $section === 'invites' ? Invitation::whereNull('draft_data')->orderByDesc('id')->get()->map(fn ($invitation) => [...$invitation->toArray(), ...$invitation->counts($now), 'can_copy_link' => $invitation->getRawOriginal('token') !== null, 'expired' => $invitation->expires_at <= $now || $batchStatuses->get($invitation->batch_id) === 'closed', 'used' => Reservation::where('invitation_id', $invitation->id)->exists()]) : [],
        ]);
    }

    public function settings(Request $r, Registration $service)
    {
        if (is_array($r->input('contacts'))) {
            $r->merge(['contacts' => array_map(function ($contact) {
                if (! is_array($contact) || ! is_string($contact['whatsapp'] ?? null)) {
                    return $contact;
                }
                $phone = preg_replace('/[\s().-]+/', '', $contact['whatsapp']);
                $phone = preg_replace('/^\+/', '', $phone);
                if (str_starts_with($phone, '0')) {
                    $phone = '62'.substr($phone, 1);
                }
                $contact['whatsapp'] = $phone;

                return $contact;
            }, $r->input('contacts'))]);
        }
        $data = $r->validate([
            'reservation_minutes' => 'required|integer|min:1|max:60',
            'announcement' => 'nullable|string|max:3000',
            'contacts' => 'sometimes|array|list|max:30',
            'contacts.*' => 'required|array:name,whatsapp',
            'contacts.*.name' => 'required|string|max:1000',
            'contacts.*.whatsapp' => ['required', 'string', 'regex:/^[1-9][0-9]{8,14}$/'],
            'race_pack_info' => 'nullable|string|max:3000',
            'race_pack_invitation_info' => 'nullable|string|max:3000',
            'jersey_sizes' => 'required|array|max:30',
            'jersey_sizes.*' => 'required|string|max:24|distinct',
        ], [
            'contacts.*.name.required' => 'Isi nama panitia.',
            'contacts.*.whatsapp.required' => 'Isi nomor WhatsApp panitia.',
            'contacts.*.whatsapp.regex' => 'Gunakan nomor WhatsApp 9–15 digit, misalnya 08… atau +62….',
        ]);
        $service->locked(function ($settings) use ($data, $r) {
            $settings->update($data);
            $this->audit($r, 'settings.updated', '1');
        });

        return redirect(self::redirectPath($r))->with('message', 'Informasi acara disimpan.');
    }

    public function faqs(Request $r, Registration $service)
    {
        $data = $r->validate([
            'faqs' => 'present|array|list|max:100',
            'faqs.*' => 'required|array:question,answer',
            'faqs.*.question' => 'required|string|max:300',
            'faqs.*.answer' => 'required|string|max:3000',
        ], [
            'faqs.present' => 'Daftar FAQ harus disertakan. Daftar boleh kosong.',
            'faqs.max' => 'Maksimal 100 FAQ dapat disimpan.',
            'faqs.*.question.required' => 'Pertanyaan wajib diisi.',
            'faqs.*.question.max' => 'Pertanyaan maksimal 300 karakter.',
            'faqs.*.answer.required' => 'Jawaban wajib diisi.',
            'faqs.*.answer.max' => 'Jawaban maksimal 3.000 karakter.',
        ]);
        $service->locked(function ($settings) use ($data, $r) {
            $settings->update($data);
            $this->audit($r, 'faqs.updated', '1');
        });

        return redirect('/admin/faq')->with('message', 'FAQ disimpan.');
    }

    public function save(Request $r, Registration $service, string $resource, ?int $id = null)
    {
        abort_unless(isset(self::MODELS[$resource]), 404);
        abort_if($resource === 'participant_types' && ! $id, 422, 'Jenis peserta tetap: Umum dan Undangan.');
        $model = self::MODELS[$resource];
        $rules = match ($resource) {
            'institutions' => ['name' => ['required', 'string', 'max:150', Rule::unique('institutions')->ignore($id)], 'prefix' => ['required', 'string', 'regex:/^[0-9]{1,8}$/', Rule::unique('institutions')->ignore($id)], 'active' => 'required|boolean'],
            'batches' => ['lane' => ($id ? 'nullable' : 'required').'|in:public,internal', 'name' => 'required|string|max:150', 'status' => 'required|in:draft,scheduled,open,closed', 'opens_at' => 'required|date', 'closes_at' => 'required|date|after:opens_at'],
            'allocations' => ['batch_id' => 'required|exists:batches,id', 'activity_id' => 'required|exists:activities,id', 'participant_type_id' => 'required|exists:participant_types,id', 'lane' => 'prohibited', 'quota' => 'required|integer|min:0|max:100000'],
            'participant_types' => ['name' => 'prohibited', 'code' => 'prohibited', 'activity_ids' => 'prohibited', 'active' => 'required|boolean'],
            'users' => ['name' => 'required|string|max:150', 'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($id)], 'password' => [$id ? 'nullable' : 'required', Password::min(12)->letters()->numbers()], 'role' => 'required|in:admin,race_pack,booth', 'active' => 'required|boolean'],
            'booths' => ['name' => 'required|string|max:150'],
        };
        $data = $r->validate($rules);
        $service->locked(function () use ($resource, $model, $id, $data, $r) {
            $item = $id ? $model::findOrFail($id) : new $model;
            if ($resource === 'institutions' && Institution::where('name_key', Institution::nameKey($data['name']))->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Nama instansi sudah ada.']);
            }
            if ($resource === 'institutions' && $id && $item->prefix !== $data['prefix'] && ($item->last_bib > 0 || Reservation::where('institution_id', $id)->exists())) {
                Registration::fail('Prefix sudah dipakai dan tidak dapat diubah.');
            }
            if ($resource === 'batches' && $id && ($data['lane'] ?? null) !== $item->lane && (Allocation::where('batch_id', $id)->exists() || Invitation::where('batch_id', $id)->exists())) {
                Registration::fail('Jalur batch yang sudah memiliki alokasi atau Undangan dikunci. Buat batch baru.');
            }
            if ($resource === 'allocations') {
                $type = ParticipantType::findOrFail($data['participant_type_id']);
                $data['lane'] = $type->code;
                $batchLane = Batch::findOrFail($data['batch_id'])->lane;
                if ($batchLane !== null && $batchLane !== $type->code) {
                    Registration::fail('Jenis peserta harus sesuai jalur batch.');
                }
                if ($id && ($item->batch_id != $data['batch_id'] || $item->activity_id != $data['activity_id'] || $item->participant_type_id != $data['participant_type_id'] || $item->lane !== $data['lane']) && ($item->manual_slots > 0 || Reservation::where('allocation_id', $id)->exists())) {
                    Registration::fail('Identitas alokasi yang sudah dipakai tidak dapat diubah. Buat alokasi baru.');
                }
                if (! in_array((int) $data['activity_id'], [1, 2, 3])) {
                    Registration::fail('Aktivitas tidak diizinkan untuk jenis peserta ini.');
                }
                $sameLegacyAllocation = $id && $item->batch_id == $data['batch_id'] && $item->activity_id == $data['activity_id'] && $item->participant_type_id == $data['participant_type_id'] && $item->lane === $data['lane'];
                if ($type->code === 'public' && (int) $data['activity_id'] !== 1 && ! $sameLegacyAllocation) {
                    Registration::fail('Alokasi baru peserta Umum hanya untuk Fun Run 5K.');
                }
                if (Allocation::where('batch_id', $data['batch_id'])->where('activity_id', $data['activity_id'])->where('participant_type_id', $data['participant_type_id'])->where('lane', $data['lane'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                    Registration::fail('Alokasi sudah ada. Ubah kuotanya pada baris yang tersedia.');
                }
                if ($id) {
                    $counts = app(Registration::class)->counts($item);
                    if ($data['quota'] < $item->manual_slots + $counts['issued'] + $counts['held'] + $counts['pending']) {
                        Registration::fail('Kuota tidak boleh lebih kecil dari tiket terbit, reservasi aktif, pendaftaran menunggu validasi, dan slot pengisian manual.');
                    }
                }
            }
            if ($resource === 'users') {
                if ($id === $r->user()->id && (! $data['active'] || $data['role'] !== 'admin')) {
                    Registration::fail('Akun admin sendiri tidak dapat dinonaktifkan atau diturunkan perannya.');
                }
                if (empty($data['password'])) {
                    unset($data['password']);
                }
            }
            if ($resource === 'booths' && ! $id) {
                $token = bin2hex(random_bytes(32));
                $data['display_token'] = $token;
                $data['display_hash'] = hash('sha256', $token);
            }
            if ($resource === 'batches') {
                $data['opens_at'] = CarbonImmutable::parse($data['opens_at'], 'Asia/Jakarta')->utc();
                $data['closes_at'] = CarbonImmutable::parse($data['closes_at'], 'Asia/Jakarta')->utc();
            }
            $item->fill($data)->save();
            if ($resource === 'batches') {
                Invitation::where('batch_id', $item->id)->update(['expires_at' => $item->closes_at]);
            }
            $this->audit($r, $resource.'.saved', (string) $item->id);
        });

        return redirect(self::redirectPath($r))->with('message', 'Perubahan disimpan.');
    }

    public function delete(Request $r, Registration $service, string $resource, int $id)
    {
        abort_unless(in_array($resource, ['institutions', 'batches', 'allocations']), 404);
        $service->locked(function () use ($r, $resource, $id) {
            $class = self::MODELS[$resource];
            $item = $class::findOrFail($id);
            $used = match ($resource) {
                'institutions' => EventSetting::where('public_institution_id', $id)->exists() || Reservation::where('institution_id', $id)->exists() || Invitation::where('institution_id', $id)->exists(),
                'allocations' => $item->manual_slots > 0 || Reservation::where('allocation_id', $id)->exists(),
                'batches' => Allocation::where('batch_id', $id)->exists() || Invitation::where('batch_id', $id)->exists(),
            };
            if ($used) {
                Registration::fail('Data sudah dirujuk. Nonaktifkan instansi atau tutup batch; data riwayat dipertahankan.');
            }
            $item->delete();
            $this->audit($r, $resource.'.deleted', (string) $id);
        });

        return redirect(self::redirectPath($r))->with('message', 'Data yang belum dipakai dihapus.');
    }

    public static function redirectPath(Request $request): string
    {
        $section = $request->route('resource') ?? match (true) {
            $request->is('admin/informasi') => 'information',
            $request->is('admin/master-instansi', 'admin/master-instansi/*') => 'institution_directory',
            $request->is('admin/bib-prefix') => 'institutions',
            $request->is('admin/undangan-peserta', 'admin/undangan-peserta/*') => 'drafts',
            $request->is('admin/validasi', 'admin/validasi/*') => 'reviews',
            $request->is('admin/faq') => 'faqs',
            $request->is('admin/booth/*/display') => 'booths',
            $request->is('admin/undangan*') => 'invites',
            default => 'summary',
        };

        return config('admin.pages')[$section]['path'] ?? '/panel';
    }

    private function audit(Request $r, string $action, string $id): void
    {
        Audit::create(['user_id' => $r->user()->id, 'action' => $action, 'subject' => $id]);
    }

    public function tickets(Request $r, ParticipantReport $report)
    {
        $filters = $report->filters($r);

        return Inertia::render('Participants', [
            'tickets' => fn () => $report->query($filters)->paginate(30)->appends($filters)->through(fn ($record) => [
                ...collect($report->row($record, true))->only(['id', 'nik', 'name', 'bib', 'lane', 'batch', 'activity', 'institution_name', 'validation_status', 'pickup_status'])->all(),
                'ticket_state' => $record->ticket_code,
                'can_collect_race_pack' => $record->ticket_code === 'valid' && $record->pickup_code === 'not_collected',
            ]),
            'status_options' => fn () => [
                'validation' => collect(ParticipantReport::STATUSES['validation'])->except('legacy')->all(),
                'pickup' => ParticipantReport::STATUSES['pickup'],
            ],
            'batches' => fn () => Batch::orderByDesc('id')->get(['id', 'name']),
            'activities' => fn () => Activity::all(['id', 'name']),
            'selected_institution' => fn () => ($filters['institution'] ?? null) === 'public' ? ['id' => 'public', 'name' => 'Umum/Perorangan', 'active' => true] : (isset($filters['institution']) ? Institution::find($filters['institution'])?->only(['id', 'name', 'active']) : null),
            'filters' => $filters,
        ]);
    }

    public function detail(Request $r, string $id, ParticipantReport $report)
    {
        abort_unless(Str::isUuid($id), 404);
        $record = $report->query()->where(fn ($query) => $query->where('id', $id)->orWhere('submission_id', $id))->first();
        abort_unless($record, 404);
        $this->audit($r, 'participant.viewed', $id);
        $data = $report->row($record, true);
        $answers = collect($report->answers($record))->only(['name', 'birth_date', 'gender', 'jersey_size', 'emergency_contact', 'province', 'regency', 'district', 'village', 'province_id', 'regency_id', 'district_id', 'village_id', 'address', 'blood_type', 'medical_history', 'is_disabled', 'has_companion'])->all();

        return response()->json([...$data, 'answers' => [...$answers, 'nik' => $data['nik'], 'whatsapp' => $data['whatsapp'], 'pickup_representative_whatsapp' => $data['pickup_representative_whatsapp']]]);
    }

    public function detailPage(Request $r, string $id, ParticipantReport $report)
    {
        $record = $report->query()->where(fn ($query) => $query->where('id', $id)->orWhere('submission_id', $id))->first();
        abort_unless($record, 404);
        $filters = collect($report->filters($r))->except('include_private')->all();
        $context = $r->validate(['page' => 'nullable|integer|min:1', 'no' => 'nullable|integer|min:1']);
        $columns = ParticipantsExport::columns();
        $data = collect($report->row($record, true))->only(array_column($columns, 'key'))->all();
        $this->audit($r, 'participant.viewed', $id);
        $backQuery = http_build_query([...$filters, 'page' => $context['page'] ?? null]);
        $cancellation = null;
        if ($record->ticket_id) {
            $ticket = Ticket::findOrFail($record->ticket_id);
            $members = $ticket->package()->get();
            $audit = Audit::where('action', 'ticket.cancelled')->where('subject', $ticket->id)->first();
            $cancellation = [
                'url' => '/admin/peserta/'.$ticket->id.'/batalkan'.($backQuery ? '?'.$backQuery : ''),
                'count' => $members->count(), 'cancelled' => $ticket->status === 'cancelled',
                'collected' => Pickup::whereIn('ticket_id', $members->modelKeys())->exists(),
                'reason' => $audit?->reason, 'at' => $audit?->created_at, 'actor' => $audit ? User::find($audit->user_id)?->name : null,
            ];
        }

        return Inertia::render('ParticipantDetail', [
            'participant' => ['no' => $context['no'] ?? null, ...$data],
            'guardian_consent_url' => ($submission = Submission::find($record->submission_id)) && isset($submission->private_data['guardian_document']) ? '/admin/validasi/'.$submission->id.'/surat-wali' : null,
            'columns' => $columns,
            'back_url' => '/admin/peserta'.($backQuery ? '?'.$backQuery : ''),
            'cancellation' => $cancellation,
        ]);
    }

    public function cancelTicket(Request $r, string $id, Registration $service, ParticipantReport $report)
    {
        $data = $r->validate(['reason' => 'required|string|min:5|max:1000', 'confirmed' => 'required|accepted', 'page' => 'nullable|integer|min:1']);
        $filters = $report->filters($r);
        $service->cancelTicket($id, $r->user(), $data['reason']);
        $query = http_build_query([...$filters, 'page' => $data['page'] ?? null]);

        return redirect('/admin/detail-peserta/'.$id.($query ? '?'.$query : ''))->with('message', 'Pendaftaran dibatalkan. Kuota kembali tersedia; tiket dan QR tidak berlaku.');
    }

    public function export(Request $r, ParticipantReport $report)
    {
        $query = $report->query($report->filters($r));
        $this->audit($r, 'participants.exported', 'xlsx:lengkap');

        return response()->streamDownload(function () use ($query, $report) {
            $book = (new ParticipantsExport)->make($query->cursor()->map(fn ($record) => $report->row($record, true)));
            try {
                (new Xlsx($book))->setPreCalculateFormulas(false)->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'peserta-hakordia-2026.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function rotateDisplay(Request $r, int $id)
    {
        $booth = Booth::findOrFail($id);
        $token = bin2hex(random_bytes(32));
        $booth->update(['display_token' => $token, 'display_hash' => hash('sha256', $token)]);
        $this->audit($r, 'booth.display_rotated', (string) $id);

        return redirect(self::redirectPath($r))->with('message', 'Tautan display diganti. Tautan lama tidak berlaku.');
    }
}
