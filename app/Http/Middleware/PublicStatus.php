<?php

namespace App\Http\Middleware;

use App\Http\Controllers\RegistrationController;
use App\Services\Registration;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class PublicStatus
{
    public function handle(Request $request, Closure $next): mixed
    {
        // Beranda publik tidak membaca/menulis sesi; formulir dan tiket tetap memakai sesi.
        $path = $request->getRequestUri();
        if (! app()->environment('production') || ! $request->isMethod('GET')
            || ! in_array($path, ['/', '/daftar'], true) || app()->isDownForMaintenance()) {
            return $next($request);
        }

        $version = (string) app(InertiaMiddleware::class)->version($request);
        $inertia = $request->header('X-Inertia') === 'true';
        $partial = $request->header('X-Inertia-Partial-Component');
        $component = $path === '/' ? 'Home' : 'Register';
        if ($component === 'Register' && ! $partial) {
            return $next($request);
        }
        if ($inertia && $request->header('X-Inertia-Version') !== $version) {
            return response('', 409, ['X-Inertia-Location' => rtrim(config('app.url'), '/').$path, 'Cache-Control' => 'no-store, private']);
        }
        if ($partial || $request->header('X-Inertia-Partial-Data')) {
            if (! $inertia || $partial !== $component
                || $request->header('X-Inertia-Partial-Data') !== 'options,server_time,invitation,public_institution') {
                return $next($request);
            }
        } else {
            $body = Cache::remember('registration:home-page:v1:'.$request->getHttpHost().':'.$version.':'.($inertia ? 'json' : 'html'), 2, function () use ($request, $version) {
                // Jangan izinkan shared props/session petugas masuk ke cache publik.
                Inertia::flushShared();
                Inertia::version($version);

                return app(RegistrationController::class)->home(app(Registration::class))->toResponse($request)->getContent();
            });

            $headers = $this->headers() + ['Content-Type' => $inertia ? 'application/json' : 'text/html; charset=UTF-8'];
            if (! $inertia) {
                unset($headers['X-Inertia']);
            }

            return response($body, 200, $headers);
        }

        $props = Cache::remember('registration:home-status:v1', 2, fn () => [
            'options' => app(Registration::class)->options(),
            'server_time' => Registration::time()->toIso8601String(),
        ]);
        if ($component === 'Register') {
            $props += ['invitation' => null, 'public_institution' => ['name' => 'Umum/Perorangan']];
        }

        return response()->json([
            'component' => $component, 'props' => $props, 'url' => $path,
            'version' => $version, 'encryptHistory' => true,
        ], 200, $this->headers());
    }

    private function headers(): array
    {
        return [
            'X-Inertia' => 'true', 'Vary' => 'X-Inertia',
            'X-Hakordia-Public-Status' => '1',
            'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
        ];
    }
}
