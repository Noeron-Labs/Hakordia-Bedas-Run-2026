<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function show(Request $request)
    {
        return Inertia::render('Account', ['account' => $request->user()->only('name', 'email')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($request->user()->id)],
            'current_password' => 'required|string',
            'password' => ['nullable', 'confirmed', Password::min(12)->letters()->numbers()],
        ]);
        try {
            DB::transaction(function () use ($data, $request) {
                $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless($user->active && in_array($user->role, ['admin', 'race_pack', 'booth'], true), 403);
                if (! Hash::check($data['current_password'], $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
                }
                $changes = ['name' => $data['name'], 'email' => $data['email']];
                if (! empty($data['password'])) {
                    $changes['password'] = $data['password'];
                    $changes['remember_token'] = Str::random(60);
                }
                $user->forceFill($changes)->save();
                Audit::create(['user_id' => $user->id, 'action' => 'account.updated', 'subject' => (string) $user->id]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages(['email' => 'Email ini sudah digunakan akun lain.']);
            }
            throw $exception;
        }
        $request->session()->regenerate();

        return redirect('/akun')->with('message', 'Pengaturan akun berhasil disimpan.');
    }
}
