<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Http\Middleware\PublicStatus;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Tests\Support\EventFixture;
use Tests\TestCase;

class PublicStatusTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_home_poll_uses_only_public_cached_props_without_starting_session(): void
    {
        $this->app['env'] = 'production';
        try {
            Cache::put('registration:home-status:v1', ['options' => [], 'server_time' => '2026-11-14T05:30:00Z'], 2);
            $headers = $this->poll('/')->headers->all();
            $this->withHeaders(array_map(fn ($values) => $values[0], $headers))->get('/')->assertOk()->assertHeader('X-Inertia', 'true')->assertJsonPath('props.options', []);
            $request = $this->poll('/');
            $response = app(PublicStatus::class)->handle($request, fn () => throw new \LogicException('Polling started web middleware'));
            $this->assertSame(200, $response->status());
            $this->assertSame(['options', 'server_time'], array_keys($response->getData(true)['props']));
            $this->assertSame('true', $response->headers->get('X-Inertia'));
            $this->assertSame([], $response->headers->getCookies());
            $this->assertFalse($request->hasSession());

            $request = $this->poll('/daftar');
            $request->headers->set('X-Inertia-Partial-Component', 'Register');
            DB::enableQueryLog();
            DB::flushQueryLog();
            $response = app(PublicStatus::class)->handle($request, fn () => throw new \LogicException('Public form poll started session'));
            $this->assertCount(0, DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame('Register', $response->getData(true)['component']);
            $this->assertSame(['options', 'server_time', 'invitation', 'public_institution'], array_keys($response->getData(true)['props']));
            $this->assertSame([], $response->headers->getCookies());
            $this->assertFalse($request->hasSession());

            foreach (['/daftar', '/daftar-undangan', '/admin', '/cek-tiket'] as $path) {
                $this->assertSame('fallback', app(PublicStatus::class)->handle($this->poll($path), fn () => 'fallback'));
            }
            foreach (['X-Inertia-Partial-Data' => 'user,options', 'X-Inertia-Partial-Component' => 'Register', 'X-Inertia' => 'false'] as $header => $value) {
                $request = $this->poll('/');
                $request->headers->set($header, $value);
                $this->assertSame('fallback', app(PublicStatus::class)->handle($request, fn () => 'fallback'));
            }
            $request = $this->poll('/');
            $request->headers->set('X-Inertia-Version', 'old-version');
            $this->assertSame(409, app(PublicStatus::class)->handle($request, fn () => 'fallback')->status());
            $request = $this->poll('/');
            $request->setMethod('POST');
            $this->assertSame('fallback', app(PublicStatus::class)->handle($request, fn () => 'fallback'));
        } finally {
            Cache::forget('registration:home-status:v1');
            $this->app['env'] = 'testing';
        }
    }

    public function test_full_public_home_is_cached_without_private_shared_data_or_cookies_and_form_stays_private(): void
    {
        [$institution, , $allocation] = $this->fixture();
        $hold = app(Registration::class)->reserve($this->input($institution, $allocation), 'existing-owner');
        $this->withoutVite();
        $this->app['env'] = 'production';
        try {
            Inertia::share('secret', 'private-shared-sentinel');
            $first = $this->get('/')->assertOk()->assertHeader('X-Hakordia-Public-Status', '1')->assertDontSee('private-shared-sentinel')->assertDontSee('csrf-token');
            $this->assertSame([], $first->headers->getCookies());
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->assertSame($first->getContent(), $this->get('/')->assertOk()->getContent());
            $this->assertCount(0, DB::getQueryLog());
            DB::disableQueryLog();

            $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(InertiaMiddleware::class)->version(Request::create('/'))];
            $json = $this->withHeaders($headers)->get('/')->assertOk()->json();
            $this->assertSame('Home', $json['component']);
            $this->assertSame(['settings', 'options', 'server_time'], array_keys($json['props']));
            $this->assertTrue($json['encryptHistory']);
            $this->flushHeaders();
            $this->withSession(['registration_owner' => 'existing-owner', 'reservation_id' => $hold->id])
                ->withHeaders($headers)->get('/daftar')->assertOk()->assertJsonPath('props.reservation.id', $hold->id)
                ->assertJsonPath('props.reservation.nik', $this->input($institution, $allocation)['nik'])->assertHeaderMissing('X-Hakordia-Public-Status')
                ->assertCookie('hakordia_active_form');
        } finally {
            DB::disableQueryLog();
            $this->app['env'] = 'testing';
        }
    }

    private function poll(string $path): Request
    {
        $request = Request::create($path);
        $request->headers->add([
            'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Home',
            'X-Inertia-Partial-Data' => 'options,server_time,invitation,public_institution',
            'X-Inertia-Version' => (string) app(InertiaMiddleware::class)->version($request),
        ]);

        return $request;
    }
}
