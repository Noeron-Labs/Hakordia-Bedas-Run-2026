<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\Batch;
use App\Models\EventSetting;
use App\Models\Identity;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Reservation;
use App\Models\Submission;
use App\Models\Ticket;
use App\Services\Admission;
use App\Services\FormProtection;
use App\Services\ParticipantName;
use App\Services\Regions;
use App\Services\Registration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class RegistrationController extends Controller
{
    public function home(Registration $service)
    {
        $settings = EventSetting::findOrFail(1);

        return Inertia::render('Home', ['settings' => [...$settings->only('announcement', 'race_pack_info', 'race_pack_invitation_info', 'faqs'), 'contacts' => $settings->committeeContacts(), 'hero_video_enabled' => (bool) config('event.hero_video_enabled')], 'options' => $service->options(), 'server_time' => Registration::time()->toIso8601String()]);
    }

    private function owner(Request $r): string
    {
        if (! $r->session()->has('registration_owner')) {
            $r->session()->put('registration_owner', bin2hex(random_bytes(32)));
        }

        return $r->session()->get('registration_owner');
    }

    public function form(Request $r, Registration $service)
    {
        $owner = $this->owner($r);
        $hold = Reservation::where('owner_hash', hash('sha256', $owner))->where('status', 'held')->where('expires_at', '>', Registration::time())->latest()->first();
        $invited = $r->routeIs('registration.invitation');
        if ($hold && ($hold->invitation_id !== null) !== $invited) {
            return redirect($hold->invitation_id ? '/daftar-undangan' : '/daftar');
        }
        $invitation = $invited ? ($hold?->invitation_id ? Invitation::findOrFail($hold->invitation_id) : $service->invitation($r->session()->get('invitation_grant'))) : null;
        $now = Registration::time();
        $batch = $invitation ? Batch::find($invitation->batch_id) : null;
        $batchAvailable = $batch && in_array($batch->status, ['scheduled', 'open']) && $batch->closes_at > $now;
        $accepting = $invitation && $invitation->active && $batchAvailable && $invitation->expires_at > $now;
        $message = ! $invitation ? 'Tautan Undangan tidak valid. Buka tautan yang diberikan panitia.'
            : (! $invitation->active ? 'Undangan dinonaktifkan. Hubungi panitia untuk reservasi baru.'
                : (! $batchAvailable ? 'Batch Undangan belum tersedia, sudah ditutup, atau telah berakhir.'
                    : ($invitation->expires_at <= $now ? 'Masa berlaku Undangan sudah berakhir.' : null)));

        $completed = Ticket::where('reservation_id', $r->session()->get('reservation_id'))->first();
        if ($completed) {
            $service->owned($completed->reservation_id, $owner);
        }
        $submitted = Submission::where('reservation_id', $r->session()->get('reservation_id'))->first();
        if ($submitted) {
            $service->owned($submitted->reservation_id, $owner);
        }
        $publicInstitution = ['name' => 'Umum/Perorangan'];
        $reservedOption = $hold ? Allocation::join('activities', 'activities.id', '=', 'allocations.activity_id')
            ->join('batches', 'batches.id', '=', 'allocations.batch_id')->join('participant_types', 'participant_types.id', '=', 'allocations.participant_type_id')
            ->where('allocations.id', $hold->allocation_id)->first(['allocations.id', 'activities.name as activity', 'batches.name as batch', 'participant_types.name as participant_type']) : null;

        if ($hold && ! $hold->invitation_id) {
            $this->prioritizeHold($hold);
        }

        return Inertia::render('Register', [
            'submission_url' => $submitted ? '/pendaftaran/'.$submitted->id : null,
            'completed_ticket_url' => $completed ? '/tiket/'.$completed->access_token : null,
            'options' => $invited ? ($invitation ? $service->options($invitation) : []) : $service->options(),
            'institutions' => $hold?->institution_id ? Institution::where('id', $hold->institution_id)->get(['id', 'name']) : [],
            'public_institution' => $publicInstitution,
            'draft' => $invited && $invitation?->getRawOriginal('draft_data') !== null && ($accepting || $hold) ? $invitation->draft_data : null,
            'reservation_option' => $reservedOption,
            'invitation' => $invited ? ['name' => $invitation?->name ?? 'Undangan', 'institution_id' => $invitation?->institution_id, 'institution_name' => $invitation?->institution_name ?? ($invitation?->institution_id ? Institution::find($invitation->institution_id)?->name : null), 'expires_at' => $invitation?->expires_at->toIso8601String(), 'accepting' => (bool) $accepting, 'message' => $message] : null,
            'registration_path' => $invited ? '/daftar-undangan' : '/daftar',
            'name_policy' => ParticipantName::policy(),
            'event_date' => config('event.date'),
            'settings' => EventSetting::findOrFail(1)->only('jersey_sizes', 'reservation_minutes'), 'reservation' => $hold ? $this->holdData($hold) : null, 'consent' => config('event.consent'), 'turnstile_key' => config('event.turnstile_site_key'), 'local_bypass' => app()->environment('local') && config('event.turnstile_local_bypass'), 'server_time' => Registration::time()->toIso8601String(),
        ]);
    }

    private function holdData(Reservation $hold): array
    {
        return [...$hold->only('id', 'allocation_id', 'institution_id', 'expires_at', 'duration_minutes', 'institution_name'), 'nik' => Identity::findOrFail($hold->identity_id)->nik, 'whatsapp' => $hold->whatsapp];
    }

    private function prioritizeHold(Reservation $hold): void
    {
        // Petunjuk prioritas trafik saja; kepemilikan, expiry dan kuota tetap diperiksa database.
        Cookie::queue(cookie('hakordia_active_form', '1', 0, '/', null, app()->environment('production'), true, false, 'lax')->withExpires($hold->expires_at));
        if (config('admission.enabled') && ($id = app(Admission::class)->visitor(request()->cookie(Admission::VISITOR)))) {
            $expires = $hold->expires_at->getTimestamp() + 45;
            Cookie::queue(cookie(Admission::HOLD, app(Admission::class)->holdPass($id, $expires), 0, '/', null, config('admission.secure_cookie'), true, false, 'lax')->withExpires($expires));
            try {
                app(Admission::class)->protect($id, $expires, $hold->id);
            } catch (Throwable) {
                logger()->warning('Antrean tidak dapat memperbarui izin; reservasi tetap tersimpan.');
            }
        }
    }

    public function reserve(Request $r, Registration $service)
    {
        $invited = $r->routeIs('registration.invitation.reserve');
        $grant = $invited ? $r->session()->get('invitation_grant', []) : null;
        $nik = $r->input('nik');
        if ($invited && is_string($nik) && preg_match('/^[0-9]{16}$/', $nik)) {
            if ($previous = $service->invitationSubmission($nik, $this->owner($r), $grant)) {
                $r->session()->put('reservation_id', $previous->reservation_id);

                return redirect('/pendaftaran/'.$previous->id);
            }
        }
        $data = $r->validate(['nik' => ['required', 'string', 'regex:/^[0-9]{16}$/'], 'whatsapp' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'], 'allocation_id' => 'required|integer|exists:allocations,id', 'institution_id' => 'nullable|integer|min:1', 'institution_name' => 'nullable|string|max:150', 'turnstile_token' => 'nullable|string|max:2048', ...($invited ? [...$this->participantRules(), ...$this->companionRules()] : ['has_companion' => 'prohibited', 'is_disabled' => 'prohibited', 'companion' => 'prohibited'])]);
        $key = 'nik:'.Registration::nikHash($data['nik']);
        if (RateLimiter::tooManyAttempts($key, 12)) {
            Registration::fail('Terlalu banyak percobaan untuk NIK ini. Coba lagi beberapa menit.');
        }
        RateLimiter::hit($key, 300);
        FormProtection::verify($r, 'registration');
        if ($invited) {
            $data = [...$data, ...app(Regions::class)->address($data)];
            if ($data['has_companion'] ?? false) {
                try {
                    $data['companion'] = [...$data['companion'], ...app(Regions::class)->address($data['companion'])];
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn ($messages, $key) => ['companion.'.$key => $messages])->all());
                }
            }
            $submission = $service->submitInvitation($data, $this->owner($r), $grant);
            $r->session()->put('reservation_id', $submission->reservation_id);

            return redirect('/pendaftaran/'.$submission->id);
        }
        $hold = $service->reserve($data, $this->owner($r), $grant);
        $r->session()->put('reservation_id', $hold->id);
        $this->prioritizeHold($hold);

        return redirect($hold->invitation_id ? '/daftar-undangan' : '/daftar');
    }

    public function confirm(Request $r, Registration $service, string $id)
    {
        $hold = $service->owned($id, $this->owner($r));
        if ($ticket = Ticket::where('reservation_id', $id)->first()) {
            return redirect('/tiket/'.$ticket->access_token);
        }
        if ($submission = Submission::where('reservation_id', $id)->first()) {
            return redirect('/pendaftaran/'.$submission->id);
        }
        $data = $r->validate($this->participantRules());
        $data = [...$data, ...app(Regions::class)->address($data)];
        $submission = $service->submit($id, $this->owner($r), $data);

        if (! $hold->invitation_id) {
            $this->releaseAdmission($id);
        }

        return redirect('/pendaftaran/'.$submission->id);
    }

    private function releaseAdmission(string $reservation): void
    {
        if (! config('admission.enabled')) {
            return;
        }
        if ($id = app(Admission::class)->visitor(request()->cookie(Admission::VISITOR))) {
            try {
                if (app(Admission::class)->release($id, $reservation)) {
                    Cookie::queue(Cookie::forget(Admission::HOLD));
                    Cookie::queue(Cookie::forget(Admission::OUTSIDE));
                }
            } catch (Throwable) {
                logger()->warning('Antrean belum dapat melepas izin; akan kedaluwarsa otomatis.');
            }
        }
    }

    private function companionRules(): array
    {
        $fields = [...$this->participantRules(), 'province' => 'exclude', 'regency' => 'exclude', 'district' => 'exclude', 'village' => 'exclude', 'nik' => ['required', 'string', 'regex:/^[0-9]{16}$/', 'different:nik'], 'whatsapp' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/']];
        $rules = ['is_disabled' => 'sometimes|boolean', 'has_companion' => 'sometimes|boolean', 'companion' => 'exclude_unless:has_companion,true|required|array:'.implode(',', array_keys($fields))];
        foreach ($fields as $key => $rule) {
            $rules['companion.'.$key] = ['exclude_unless:has_companion,true', ...(is_array($rule) ? $rule : explode('|', $rule))];
        }

        return $rules;
    }

    private function participantRules(): array
    {
        return ['name' => 'required|string|max:150', 'name_initial_confirmed' => 'sometimes|boolean', 'guardian_consent' => 'nullable|file|mimes:pdf,jpg,jpeg,png|extensions:pdf,jpg,jpeg,png|max:5120', 'birth_date' => 'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Jakarta')->format('Y-m-d'), 'emergency_contact' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'], 'address' => 'required|string|max:1000', 'jersey_size' => 'required|string|max:24', 'blood_type' => 'required|in:A,B,AB,O,Tidak tahu', 'medical_history' => 'nullable|string|max:2000', 'consent' => 'required|accepted', ...Regions::rules()];
    }

    public function cancel(Request $r, Registration $service, string $id)
    {
        $hold = $service->owned($id, $this->owner($r));
        $service->cancel($id, $this->owner($r));
        if (! $hold->invitation_id) {
            $this->releaseAdmission($id);
        }

        return redirect($hold->invitation_id ? '/daftar-undangan' : '/daftar')->with('message', 'Reservasi dibatalkan. Slot telah dilepas.');
    }
}
