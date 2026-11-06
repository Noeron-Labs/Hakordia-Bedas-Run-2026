<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class InertiaMiddleware extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request),
            'admin_navigation' => $request->user()?->role === 'admin' ? config('admin.pages') : [],
            'user' => $request->user()?->only('id', 'name', 'role'),
            'flash' => ['message' => fn () => $request->session()->get('message'),
                'invitation_url' => fn () => $request->user()?->role === 'admin' && $request->is('admin/undangan-internal') ? $request->session()->get('invitation_url') : null],
        ];
    }
}
