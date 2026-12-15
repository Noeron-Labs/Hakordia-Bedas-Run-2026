<?php

namespace App\Providers;

use App\Services\Admission;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Admission::class, fn () => new Admission(config('admission'), (string) config('app.key')));
    }

    public function boot(): void
    {
        // TLS berakhir di proxy; URL publik production mengikuti skema APP_URL.
        if ($this->app->environment('production') && parse_url(config('app.url'), PHP_URL_SCHEME) === 'https') {
            URL::forceScheme('https');
            Paginator::currentPathResolver(fn () => URL::current());
        }

        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(10)->by($r->ip()), Limit::perMinute(5)->by(hash('sha256', strtolower((string) $r->input('email'))))]);
        RateLimiter::for('reservation', fn (Request $r) => [Limit::perMinute(600)->by($r->ip()), Limit::perMinute(20)->by($r->session()->getId())]);
        RateLimiter::for('confirmation', fn (Request $r) => [Limit::perMinute(600)->by($r->ip()), Limit::perMinute(20)->by($r->session()->getId())]);
        RateLimiter::for('regions', fn (Request $r) => [Limit::perMinute(1200)->by($r->ip()), Limit::perMinute(60)->by($r->session()->getId())]);
        RateLimiter::for('ticket_lookup', fn (Request $r) => [Limit::perMinute(40)->by($r->ip()), Limit::perMinute(10)->by($r->session()->getId())]);
        RateLimiter::for('display', fn (Request $r) => [Limit::perMinute(300)->by(hash('sha256', (string) $r->route('token')).':'.$r->ip()), Limit::perMinute(1200)->by($r->ip())]);
        RateLimiter::for('race-pack-pair-code', fn (Request $r) => [Limit::perMinute(12)->by('user:'.$r->user()->id), Limit::perMinute(120)->by('ip:'.$r->ip())]);
        RateLimiter::for('race-pack-pair-state', fn (Request $r) => Limit::perMinute(60)->by($r->session()->getId()));
        Inertia::encryptHistory();
    }
}
