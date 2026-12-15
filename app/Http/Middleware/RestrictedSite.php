<?php

namespace App\Http\Middleware;

use App\Services\SiteAccess;
use Closure;
use Illuminate\Http\Request;
use Throwable;

class RestrictedSite
{
    public function handle(Request $request, Closure $next): mixed
    {
        $allowed = false;
        try {
            $gate = app()->bound(SiteAccess::class) ? app(SiteAccess::class) : SiteAccess::load((string) config('app.key'));
            if ($gate->unlocks($request->method(), $request->getRequestUri())) {
                return redirect('/', 303)->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'])
                    ->withCookie(cookie(SiteAccess::COOKIE, $gate->cookie(time() + 604800), 10080, '/', null, $request->isSecure() || app()->environment('production'), true, false, 'lax'));
            }
            $allowed = $gate->allows($request->method(), $request->getRequestUri(), $request->cookies->all());
        } catch (Throwable) {
            // Missing/corrupt credentials never grant access.
        }

        if ($allowed) {
            return $next($request);
        }

        if ($request->header('X-Inertia') === 'true') {
            return response('', 409, ['X-Inertia-Location' => '/', 'Cache-Control' => 'no-store, private']);
        }

        return response(file_get_contents(public_path('site-preparation.html')), 503,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'Retry-After' => '300']);
    }
}
