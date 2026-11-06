<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class FormProtection
{
    public static function verify(Request $request, string $action): void
    {
        if (app()->environment(['local', 'testing']) && config('event.turnstile_local_bypass')) {
            return;
        }
        if (! config('event.turnstile_secret_key') || ! config('event.turnstile_hostname')) {
            Registration::fail('Formulir belum siap. Konfigurasi perlindungan formulir diperlukan.');
        }
        try {
            $result = Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', ['secret' => config('event.turnstile_secret_key'), 'response' => $request->input('turnstile_token', ''), 'remoteip' => $request->ip()])->json();
        } catch (ConnectionException $exception) {
            Registration::fail('Pemeriksaan keamanan belum tersambung. Silakan coba kembali.');
        }
        if (empty($result['success']) || ($result['hostname'] ?? '') !== config('event.turnstile_hostname') || ($result['action'] ?? '') !== $action) {
            Registration::fail('Pemeriksaan keamanan gagal. Silakan ulangi.');
        }
    }
}
