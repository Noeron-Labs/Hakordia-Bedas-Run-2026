<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HttpsUrlsTest extends TestCase
{
    private function configurePublicUrl(string $environment, string $url): void
    {
        $this->app['env'] = $environment;
        config(['app.url' => $url]);
        $this->app->getProvider(AppServiceProvider::class)->boot();
        app(Vite::class)->useHotFile(storage_path('framework/testing/https-urls.hot'));

        Route::get('/__test/asset-links', fn () => response((string) app(Vite::class)(['resources/js/app.tsx'])));
        Route::get('/__test/redirect', fn () => redirect('/masuk'));
    }

    public function test_https_production_generates_secure_vite_assets_and_redirects_behind_http_proxy(): void
    {
        $this->configurePublicUrl('production', 'https://event.test');

        $response = $this->get('http://event.test/__test/asset-links')->assertOk();
        $this->assertMatchesRegularExpression('~href="https://event\.test/build/assets/[^" ]+\.css"~', $response->getContent());
        $this->assertMatchesRegularExpression('~src="https://event\.test/build/assets/[^" ]+\.js"~', $response->getContent());
        $response->assertDontSee('http://event.test/build/');
        $this->get('http://event.test/__test/redirect')->assertRedirect('https://event.test/masuk');
    }

    public function test_local_http_still_works_when_app_url_is_https(): void
    {
        $this->configurePublicUrl('local', 'https://event.test');

        $response = $this->get('http://event.test/__test/asset-links')->assertOk();
        $response->assertSee('http://event.test/build/', false);
        $response->assertDontSee('https://event.test/build/');
        $this->get('http://event.test/__test/redirect')->assertRedirect('http://event.test/masuk');
    }

    public function test_production_http_is_not_forced_when_https_is_not_configured(): void
    {
        $this->configurePublicUrl('production', 'http://event.test');

        $this->get('http://event.test/__test/asset-links')->assertOk()->assertSee('http://event.test/build/', false);
        $this->get('http://event.test/__test/redirect')->assertRedirect('http://event.test/masuk');
    }
}
