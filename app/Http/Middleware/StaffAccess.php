<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class StaffAccess
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        abort_unless($request->user()?->active && in_array($request->user()->role, $roles, true), 403, 'Akses tidak diizinkan.');

        return $next($request);
    }
}
