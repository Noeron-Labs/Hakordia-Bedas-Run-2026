<?php

namespace Tests\Feature;

use App\Services\Admission;
use App\Services\SiteAccess;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiteAccessTest extends TestCase
{
    private string $token;

    private SiteAccess $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = bin2hex(random_bytes(32));
        $this->gate = new SiteAccess(['enabled' => true, 'token_hash' => hash('sha256', $this->token)], (string) config('app.key'));
        $this->app->instance(SiteAccess::class, $this->gate);
    }

    public function test_public_pages_direct_posts_and_partial_requests_are_blocked_without_database_queries(): void
    {
        DB::listen(fn () => $this->fail('Gerbang tertutup tidak boleh membaca/menulis database.'));
        foreach (['/', '/cek-tiket', '/persuratan', '/daftar', '/waiting-room.html', '/antrean/status', '/antrean/pulihkan'] as $path) {
            $this->get($path)->assertStatus(503)->assertSee('Website sedang dipersiapkan.')->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->post('/reservasi', [])->assertStatus(503);
        $this->post('/cek-tiket', [])->assertStatus(503);
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Home', 'X-Inertia-Partial-Data' => 'options,server_time,invitation,public_institution'])
            ->get('/')->assertStatus(409)->assertHeader('X-Inertia-Location', '/');
    }

    public function test_only_secret_get_url_grants_signed_cookie_and_redirects_to_clean_url(): void
    {
        $this->get('/akses-khusus/'.str_repeat('0', 64))->assertStatus(503)->assertCookieMissing(SiteAccess::COOKIE);
        $this->post('/akses-khusus/'.$this->token)->assertStatus(503)->assertCookieMissing(SiteAccess::COOKIE);
        $response = $this->get('https://localhost/akses-khusus/'.$this->token);
        $response->assertStatus(303)->assertRedirect('/')->assertCookie(SiteAccess::COOKIE)->assertHeader('Referrer-Policy', 'no-referrer');
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === SiteAccess::COOKIE);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertTrue($this->gate->allows('GET', '/', [SiteAccess::COOKIE => $cookie->getValue()]));
        $this->assertStringNotContainsString($this->token, $response->getContent());
    }

    public function test_valid_access_does_not_replace_staff_login_and_disabled_gate_restores_public_access(): void
    {
        $this->withUnencryptedCookie(SiteAccess::COOKIE, $this->gate->cookie(time() + 600));
        $this->get('/admin/peserta')->assertRedirect('/masuk');
        $this->get('/masuk')->assertOk();
        $this->get('/cek-tiket')->assertOk();
        $this->app->instance(SiteAccess::class, new SiteAccess(['enabled' => false], (string) config('app.key')));
        $this->withUnencryptedCookie(SiteAccess::COOKIE, 'forged')->get('/cek-tiket')->assertOk();
    }

    public function test_cookie_forgery_expiry_and_link_rotation_cannot_bypass_access(): void
    {
        foreach (['1', $this->gate->cookie(time() - 1), $this->gate->cookie(time() + 604900), '1795000000.'.str_repeat('0', 64)] as $cookie) {
            $this->assertFalse($this->gate->allows('GET', '/', [SiteAccess::COOKIE => $cookie]));
        }
        $this->assertFalse((new SiteAccess(['enabled' => true, 'token_hash' => str_repeat('a', 64)], (string) config('app.key')))
            ->allows('GET', '/', [SiteAccess::COOKIE => $this->gate->cookie(time() + 600)]));
        $this->withUnencryptedCookie(SiteAccess::COOKIE, 'forged')->get('/cek-tiket')->assertStatus(503);
    }

    public function test_existing_bearer_links_owned_form_endpoints_and_staff_routes_keep_their_checks(): void
    {
        $token = str_repeat('a', 64);
        foreach (['/up', '/masuk', '/panel', '/akun', '/admin/peserta', '/petugas/race-pack', '/undangan/'.$token, '/tiket/'.$token, '/tiket/'.$token.'/qr', '/display/'.$token.'/state', '/daftar-undangan', '/wilayah/provinces', '/instansi'] as $path) {
            $this->assertTrue($this->gate->allows('GET', $path, []), $path);
        }
        $this->assertTrue($this->gate->allows('POST', '/reservasi-undangan', []));
        $this->assertTrue($this->gate->allows('POST', '/reservasi/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/konfirmasi', []));
        foreach (['/administer', '/petugaspalsu', '/tiket/not-a-token', '/tiket/'.$token.'/other', '/cek-tiket', '/daftar'] as $path) {
            $this->assertFalse($this->gate->allows('GET', $path, []), $path);
        }
        $admission = new Admission(['enabled' => false], (string) config('app.key'));
        $this->assertTrue($this->gate->allows('GET', '/daftar', [Admission::HOLD => $admission->holdPass($token, time() + 180)]));
        $this->assertFalse($this->gate->allows('GET', '/daftar', [Admission::HOLD => '1']));
    }

    public function test_control_command_only_changes_its_private_file_and_stays_enabled_until_disabled(): void
    {
        $path = SiteAccess::path();
        if (is_file($path)) {
            $this->markTestSkipped('Konfigurasi akses lokal yang sudah aktif dipertahankan.');
        }
        DB::listen(fn () => $this->fail('Perintah akses tidak boleh mengubah database.'));
        try {
            $this->artisan('site:access enable')->assertSuccessful();
            $this->assertTrue(SiteAccess::load((string) config('app.key'))->enabled());
            $this->assertSame(0600, fileperms($path) & 0777);
            $this->assertStringNotContainsString('expires', file_get_contents($path));
            $this->artisan('site:access status')->expectsOutput('Akses publik dibatasi.')->assertSuccessful();
            $this->artisan('site:access disable')->assertSuccessful();
            $this->assertFalse(SiteAccess::load((string) config('app.key'))->enabled());
            $this->artisan('site:access disable')->assertSuccessful();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
