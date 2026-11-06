<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(10)->by($r->ip()), Limit::perMinute(5)->by(hash('sha256', strtolower((string) $r->input('email'))))]);
        RateLimiter::for('reservation', fn (Request $r) => [Limit::perMinute(600)->by($r->ip()), Limit::perMinute(20)->by($r->session()->getId())]);
        RateLimiter::for('ticket_lookup', fn (Request $r) => [Limit::perMinute(40)->by($r->ip()), Limit::perMinute(10)->by($r->session()->getId())]);
        RateLimiter::for('display', fn (Request $r) => [Limit::perMinute(300)->by(hash('sha256', (string) $r->route('token')).':'.$r->ip()), Limit::perMinute(1200)->by($r->ip())]);
        Inertia::encryptHistory();
    }
}
