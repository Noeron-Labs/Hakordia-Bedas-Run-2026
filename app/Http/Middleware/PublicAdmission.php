<?php

namespace App\Http\Middleware;

use App\Models\Reservation;
use App\Services\Admission;
use App\Services\Registration;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

class PublicAdmission
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! config('admission.enabled')) {
            return $next($request);
        }
        // Existing owned holds survive rollout, queue outages and expired entry permission.
        $owner = $request->session()->get('registration_owner');
        $hold = is_string($owner) ? Reservation::where('owner_hash', hash('sha256', $owner))
            ->whereNull('invitation_id')->where('status', 'held')->where('expires_at', '>', Registration::time())->exists() : false;
        if ($hold) {
            return $next($request);
        }
        try {
            if (app(Admission::class)->allowed($request->cookie(Admission::VISITOR))) {
                return $next($request);
            }
        } catch (Throwable) {
            // Admission failure cannot bypass the gate; confirmation routes remain independent.
        }

        return $request->header('X-Inertia') === 'true'
            ? Inertia::location('/waiting-room.html')
            : redirect('/waiting-room.html')->withHeaders(['Cache-Control' => 'no-store, private']);
    }
}
