<?php

use App\Models\Reservation;
use App\Models\User;
use App\Services\Admission;
use App\Services\GuardianConsent;
use App\Services\Registration;
use App\Services\SiteAccess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('site:access {action : enable, disable, atau status}', function () {
    $action = $this->argument('action');
    if (! in_array($action, ['enable', 'disable', 'status'], true)) {
        $this->error('Gunakan enable, disable, atau status.');

        return 1;
    }
    if ($action === 'status') {
        $this->info(SiteAccess::load((string) config('app.key'))->enabled() ? 'Akses publik dibatasi.' : 'Akses publik terbuka.');

        return 0;
    }
    $path = SiteAccess::path();
    $file = tempnam(dirname($path), 'site-access-');
    $token = $action === 'enable' ? bin2hex(random_bytes(32)) : null;
    try {
        chmod($file, 0600);
        if (file_put_contents($file, json_encode(['enabled' => $token !== null, 'token_hash' => $token ? hash('sha256', $token) : null], JSON_THROW_ON_ERROR)) === false
            || ! rename($file, $path)) {
            throw new RuntimeException('Pengaturan akses gagal disimpan.');
        }
    } finally {
        if (is_file($file)) {
            unlink($file);
        }
    }
    $this->info($token ? 'Akses publik dibatasi sampai site:access disable dijalankan. Simpan tautan ini secara privat:' : 'Akses publik dibuka kembali.');
    if ($token) {
        $this->line(rtrim(config('app.url'), '/').'/akses-khusus/'.$token);
    }

    return 0;
})->purpose('Batasi/buka akses publik tanpa mengubah database atau antrean.');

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

// Rebuild admission only when uninitialized, without resetting sessions, quota or FIFO.
Artisan::command('admission:prepare', function () {
    $holds = Reservation::whereNull('invitation_id')->where('status', 'held')
        ->where('expires_at', '>', Registration::time())->get(['id', 'expires_at'])
        ->mapWithKeys(fn ($hold) => [$hold->id => $hold->expires_at->getTimestamp() + 45])->all();
    $created = app(Admission::class)->prepare($holds);
    $this->info($created ? 'Antrean disiapkan; reservasi aktif tetap dilindungi.' : 'Antrean sudah siap; urutan dan izin akses dipertahankan.');
})->purpose('Siapkan antrean Umum tanpa mengubah data pendaftaran');

Artisan::command('admission:refresh-status', function (Registration $service, Admission $gate) {
    if (! config('admission.enabled')) {
        return;
    }
    $at = $gate->clock();
    $snapshot = $service->admissionSnapshot();
    $this->info('Status pendaftaran Umum: '.$gate->publishAvailability($snapshot['options'], [
        'remaining' => $snapshot['remaining'], 'holds' => $snapshot['holds'], 'at' => $at,
    ]));
    $gate->fill();
})->purpose('Perbarui status publik antrean tanpa membaca database pada setiap polling');
Schedule::command('admission:refresh-status')->everyFiveSeconds()->withoutOverlapping(1);
