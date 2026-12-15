<?php

use App\Http\Controllers\AdminController;
use App\Http\Middleware\InertiaMiddleware;
use App\Http\Middleware\PrivateResponse;
use App\Http\Middleware\PublicAdmission;
use App\Http\Middleware\PublicStatus;
use App\Http\Middleware\RestrictedSite;
use App\Http\Middleware\StaffAccess;
use App\Models\Reservation;
use App\Services\Admission;
use App\Services\SiteAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(PublicStatus::class);
        $middleware->prepend(RestrictedSite::class);
        $middleware->web(append: [InertiaMiddleware::class, PrivateResponse::class]);
        $middleware->alias(['staff' => StaffAccess::class, 'public.admission' => PublicAdmission::class]);
        $middleware->encryptCookies(except: [Admission::VISITOR, Admission::HOLD, Admission::OUTSIDE, SiteAccess::COOKIE]);
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: array_map('trim', explode(',', $proxies)));
        }
        $middleware->redirectGuestsTo('/masuk');
        $middleware->redirectUsersTo('/panel');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->isMethod('post') && $request->is('masuk')) {
                $exception->redirectTo('/masuk');
            } elseif ($request->isMethod('post') && $request->is('cek-tiket')) {
                $exception->redirectTo('/cek-tiket');
            } elseif ($request->isMethod('post') && $request->is('reservasi', 'reservasi-undangan')) {
                $exception->redirectTo($request->routeIs('registration.invitation.reserve') ? '/daftar-undangan' : '/daftar');
            } elseif ($request->isMethod('post') && $request->is('reservasi/*/konfirmasi')) {
                $invited = Reservation::where('id', $request->route('id'))->value('invitation_id');
                $exception->redirectTo($invited ? '/daftar-undangan' : '/daftar');
            } elseif ($request->is('akun')) {
                $exception->redirectTo('/akun');
            } elseif ($request->is('admin/*')) {
                $exception->redirectTo(AdminController::redirectPath($request));
            }
        });
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if (! $request->expectsJson() && ! app()->environment('testing') && in_array($response->getStatusCode(), [403, 404, 419, 429, 500, 503])) {
                return Inertia::render('Error', ['status' => $response->getStatusCode()])->toResponse($request)->setStatusCode($response->getStatusCode())->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
            }

            return $response;
        });
        $exceptions->dontFlash(['companion', 'is_disabled', 'has_companion', 'nik', 'whatsapp', 'address', 'gender', 'province_id', 'regency_id', 'district_id', 'village_id', 'province', 'regency', 'district', 'village', 'birth_date', 'emergency_contact', 'medical_history', 'blood_type', 'password', 'password_confirmation', 'token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
