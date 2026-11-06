<?php

use App\Models\User;
use App\Services\GuardianConsent;
use App\Services\Registration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('create:admin', function () {
    $name = $this->ask('Nama admin');
    $email = $this->ask('Email admin');
    $password = $this->secret('Kata sandi (minimal 12 karakter, huruf dan angka)');
    $validator = Validator::make(compact('name', 'email', 'password'), ['name' => 'required|string|max:150', 'email' => 'required|email|unique:users,email', 'password' => ['required', Password::min(12)->letters()->numbers()]]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    $data = $validator->validated();
    User::create([...$data, 'role' => 'admin', 'active' => true]);
    $this->info('Admin dibuat.');

    return 0;
})->purpose('Buat akun admin tanpa kata sandi bawaan.')->setAliases(['app:create-admin']);

Artisan::command('database:reset', function () {
    $database = DB::connection()->getDatabaseName();
    $this->warn("Seluruh tabel dan data pada database {$database} (".app()->environment().') akan dihapus, termasuk akun admin, peserta, tiket, dan kuota.');
    if (! $this->confirm('Hapus seluruh data dan bangun ulang database?', false)) {
        $this->info('Reset dibatalkan.');

        return 1;
    }

    $result = $this->call('migrate:fresh', ['--force' => true]);
    if ($result === 0) {
        $this->info('Database direset. Jalankan php artisan create:admin untuk membuat admin baru.');
    }

    return $result;
})->purpose('Hapus seluruh tabel dan jalankan ulang migration setelah konfirmasi.');

Artisan::command('app:expire-reservations', function (Registration $service) {
    $this->info('Reservasi kedaluwarsa: '.$service->expire());
});
Schedule::command('app:expire-reservations')->everyMinute()->withoutOverlapping();

Artisan::command('app:prune-guardian-consents', function (GuardianConsent $service) {
    $this->info('Berkas tanpa pengajuan dibersihkan: '.$service->prune());
})->purpose('Hapus berkas surat wali tanpa pengajuan yang berumur lebih dari 24 jam.');
Schedule::command('app:prune-guardian-consents')->daily()->withoutOverlapping();
