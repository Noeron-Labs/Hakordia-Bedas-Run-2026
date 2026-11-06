<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\Ticket;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RealHttpTest extends TestCase
{
    use DatabaseMigrations,EventFixture;

    public function test_real_http_with_csrf_session_and_png_download(): void
    {
        [$i,$b,$a] = $this->fixture();
        config(['services.emsifa.url' => 'https://emsifa.test/v2']);
        $regionKey = \App\Services\Regions::cacheKey('villages/32.73.01.1001');
        \Illuminate\Support\Facades\Cache::store('file')->put($regionKey, $this->regionResponses()['villages/32.73.01.1001'], 300);
        $admin = $this->admin();
        $password = bin2hex(random_bytes(12)).'a1';
        $admin->update(['password' => $password]);
        $db = config('database.connections.pgsql');
        $env = ['APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:18080', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'], 'NIK_HMAC_KEY' => config('event.nik_hmac_key'), 'TURNSTILE_LOCAL_BYPASS' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'database', 'QUEUE_CONNECTION' => 'sync'];
        $server = new Process([PHP_BINARY, 'artisan', 'serve', '--host=127.0.0.1', '--port=18080', '--no-reload'], base_path(), $env);
        $server->setEnv([...$env, 'EMSIFA_URL' => 'https://emsifa.test/v2', 'EMSIFA_CACHE_STORE' => 'file']);
        $server->start();
        try {
            $jar = new CookieJar;
            $client = Http::baseUrl('http://127.0.0.1:18080')->withOptions(['cookies' => $jar, 'allow_redirects' => false])->timeout(5);
            $ready = false;
            for ($n = 0; $n < 40; $n++) {
                try {
                    if ($client->get('/up')->successful()) {
                        $ready = true;
                        break;
                    }
                } catch (\Throwable) {
                }usleep(100000);
            }
            $this->assertTrue($ready, 'Server HTTP uji tidak siap.');
            $this->assertSame(200, $client->get('/masuk')->status());
            $csrf = fn () => ['X-XSRF-TOKEN' => urldecode($jar->getCookieByName('XSRF-TOKEN')->getValue()), 'Origin' => 'http://127.0.0.1:18080'];
            $this->assertSame(419, $client->acceptJson()->post('/masuk', ['email' => $admin->email, 'password' => $password])->status());
            $inertia = ['Accept' => 'text/html', 'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/masuk'))];
            $client->get('/');
            $failed = $client->replaceHeaders([...$inertia, ...$csrf()])->post('/masuk', ['email' => $admin->email, 'password' => 'synthetic-wrong-password']);
            $this->assertSame(302, $failed->status());
            $this->assertSame('http://127.0.0.1:18080/masuk', $failed->header('Location'));
            $loginPage = $client->replaceHeaders($inertia)->get('/masuk');
            $this->assertSame('Login', $loginPage->json('component'));
            $this->assertSame('Email atau kata sandi salah.', $loginPage->json('props.errors.email'));
            $this->assertStringNotContainsString('synthetic-wrong-password', $loginPage->body());
            $login = $client->replaceHeaders(['Accept' => 'application/json', ...$csrf()])->post('/masuk', ['email' => $admin->email, 'password' => $password]);
            $this->assertSame(302, $login->status(), $login->body());
            $client->get('/');
            $this->assertSame('http://127.0.0.1:18080/panel', $client->get('/masuk')->header('Location'));
            $inertia = ['Accept' => 'text/html', 'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/panel'))];
            $this->assertSame(200, $client->replaceHeaders($inertia)->get('/panel')->status());
            $created = $client->replaceHeaders([...$inertia, ...$csrf()])->post('/admin/data/institutions', ['name' => 'Instansi Uji HTTP Redirect', 'prefix' => '88', 'active' => true]);
            $this->assertSame('http://127.0.0.1:18080/admin/instansi', $created->header('Location'));
            $institution = Institution::where('prefix', '88')->firstOrFail();
            $deleted = $client->replaceHeaders([...$inertia, ...$csrf()])->delete('/admin/data/institutions/'.$institution->id);
            $this->assertSame(303, $deleted->status());
            $this->assertSame('http://127.0.0.1:18080/admin/instansi', $deleted->header('Location'));
            $invalid = $client->replaceHeaders([...$inertia, ...$csrf()])->post('/admin/data/institutions', ['name' => '', 'prefix' => '88', 'active' => true]);
            $this->assertSame('http://127.0.0.1:18080/admin/instansi', $invalid->header('Location'));
            $panel = $client->replaceHeaders($inertia)->get('/admin/instansi');
            $this->assertNotEmpty($panel->json('props.errors.name'));
            $preview = $client->replaceHeaders(['Accept' => 'application/json', ...$csrf()])->acceptJson()->post('/petugas/race-pack/scan', ['token' => str_repeat('a', 64)]);
            $this->assertSame(404, $preview->status(), $preview->body());
            $this->assertSame(200, $client->get('/daftar')->status());
            $reserve = $client->replaceHeaders(['Accept' => 'application/json', ...$csrf()])->post('/reservasi', $this->input($i, $a));
            $this->assertSame(302, $reserve->status(), $reserve->body());
            $id = Reservation::firstOrFail()->id;
            $confirm = $client->replaceHeaders(['Accept' => 'application/json', ...$csrf()])->post('/reservasi/'.$id.'/konfirmasi', [...$this->answers(), 'name' => str_repeat('W', 150)]);
            $this->assertSame(302, $confirm->status(), $confirm->body());
            $this->assertSame(0, Ticket::count());
            $submission = \App\Models\Submission::sole();
            $this->assertSame('http://127.0.0.1:18080/pendaftaran/'.$submission->id, $confirm->header('Location'));
            $approval = $client->replaceHeaders(['Accept' => 'application/json', ...$csrf()])->post('/admin/validasi/'.$submission->id, ['decision' => 'valid']);
            $this->assertSame(302, $approval->status(), $approval->body());
            $t = Ticket::firstOrFail();
            $client->get('/');
            $duplicate = $client->replaceHeaders([...$inertia, ...$csrf()])->post('/reservasi', $this->input($i, $a));
            $this->assertSame(302, $duplicate->status());
            $this->assertSame('http://127.0.0.1:18080/daftar', $duplicate->header('Location'));
            $registrationPage = $client->replaceHeaders($inertia)->get('/daftar');
            $this->assertSame('NIK ini sudah terdaftar. Gunakan tautan tiket yang telah disimpan atau hubungi panitia.', $registrationPage->json('props.errors.nik'));
            $this->assertSame(1, Ticket::count());
            $this->assertSame(1, Reservation::count());
            $png = $client->get('/tiket/'.$t->access_token.'/unduh');
            $this->assertSame(200, $png->status());
            $this->assertSame("\x89PNG\r\n\x1a\n", substr($png->body(), 0, 8));
            $image = imagecreatefromstring($png->body());
            $luminance = '';
            for ($y = 0; $y < imagesy($image); $y++) {
                for ($x = 0; $x < imagesx($image); $x++) {
                    $pixel = imagecolorat($image, $x, $y);
                    $luminance .= chr(((($pixel >> 16) & 255) + 2 * (($pixel >> 8) & 255) + ($pixel & 255)) >> 2);
                }
            }
            $decoder = new Process(['node', base_path('tests/Support/decode-qr.mjs'), (string) imagesx($image), (string) imagesy($image), $t->qr_token], base_path());
            $decoder->setInput($luminance);
            $decoder->mustRun();
            $this->assertSame('QR cocok', trim($decoder->getOutput()));
            file_put_contents(sys_get_temp_dir().'/hakordia-ticket-test.png', $png->body());
            file_put_contents(sys_get_temp_dir().'/hakordia-ticket-test-token', $t->qr_token);
        } finally {
            $server->stop(2);
            \Illuminate\Support\Facades\Cache::store('file')->forget($regionKey);
        }
    }
}
