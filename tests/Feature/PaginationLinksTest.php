<?php

namespace Tests\Feature;

use App\Http\Middleware\InertiaMiddleware;
use App\Providers\AppServiceProvider;
use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Tests\Support\EventFixture;
use Tests\TestCase;

class PaginationLinksTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_participant_and_review_pagination_work_behind_http_proxy_without_losing_filters(): void
    {
        [$institution, $batch, $allocation] = $this->fixture(40);
        $service = app(Registration::class);
        for ($number = 1; $number <= 31; $number++) {
            $owner = 'pagination-'.$number;
            $hold = $service->reserve($this->input($institution, $allocation, $number), $owner);
            $service->submit($hold->id, $owner, [...$this->answers(), 'name' => 'Peserta Sintetis '.$number]);
        }
        $this->actingAs($this->admin())->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(InertiaMiddleware::class)->version(Request::create('/admin/peserta')),
        ]);
        $this->app['env'] = 'production';
        config(['app.url' => 'https://event.test']);
        $this->app->getProvider(AppServiceProvider::class)->boot();

        try {
            foreach ([
                ['/admin/peserta', 'tickets', 30, ['institution' => 'public', 'validation' => 'pending', 'batch' => (string) $batch->id]],
                ['/admin/validasi', 'submissions', 25, ['institution' => 'public', 'status' => 'pending', 'sort' => 'oldest']],
            ] as [$path, $prop, $perPage, $filters]) {
                $first = $this->getJson('http://event.test'.$path.'?'.http_build_query($filters))->assertOk()
                    ->assertJsonPath('props.'.$prop.'.total', 31)
                    ->assertJsonPath('props.'.$prop.'.current_page', 1)
                    ->assertJsonCount($perPage, 'props.'.$prop.'.data');
                $next = $first->json('props.'.$prop.'.next_page_url');
                $this->assertStringStartsWith('https://event.test'.$path.'?', $next);
                parse_str(parse_url($next, PHP_URL_QUERY), $query);
                $this->assertEquals([...$filters, 'page' => '2'], $query);
                $links = collect($first->json('props.'.$prop.'.links'))->pluck('url')->filter()->all();
                $this->assertContains($next, $links);

                // Simulasikan TLS yang berakhir di proxy pada setiap request halaman.
                $second = $this->getJson(preg_replace('/^https:/', 'http:', $next))->assertOk()
                    ->assertJsonPath('props.'.$prop.'.current_page', 2)
                    ->assertJsonPath('props.'.$prop.'.total', 31)
                    ->assertJsonCount(31 - $perPage, 'props.'.$prop.'.data');
                $firstIds = array_column($first->json('props.'.$prop.'.data'), 'id');
                $secondIds = array_column($second->json('props.'.$prop.'.data'), 'id');
                $this->assertCount(0, array_intersect($firstIds, $secondIds));
                $this->assertCount(31, array_unique([...$firstIds, ...$secondIds]));
                foreach ($filters as $key => $value) {
                    $second->assertJsonPath('props.filters.'.$key, $value);
                }
                $back = $second->json('props.'.$prop.'.prev_page_url');
                $this->assertStringStartsWith('https://event.test'.$path.'?', $back);
                $this->getJson(preg_replace('/^https:/', 'http:', $back))->assertOk()
                    ->assertJsonPath('props.'.$prop.'.current_page', 1)
                    ->assertJsonPath('props.'.$prop.'.data', $first->json('props.'.$prop.'.data'));
            }
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
