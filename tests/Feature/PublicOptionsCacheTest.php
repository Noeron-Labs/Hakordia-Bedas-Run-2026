<?php

namespace Tests\Feature;

use App\Services\Registration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\EventFixture;
use Tests\TestCase;

class PublicOptionsCacheTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_cached_public_status_does_not_allow_claiming_the_last_slot_twice(): void
    {
        [$institution, , $allocation] = $this->fixture(1);
        $service = app(Registration::class);
        $this->app['env'] = 'production';
        try {
            $first = $service->options();
            $this->assertSame(1, $first[0]['available']);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->assertSame($first, $service->options());
            $this->assertCount(0, DB::getQueryLog());
            DB::disableQueryLog();

            $service->reserve($this->input($institution, $allocation), 'owner');
            $this->assertSame(1, $service->options()[0]['available']);
            try {
                $service->reserve($this->input($institution, $allocation, 2), 'other');
                $this->fail('Cached availability allowed overselling');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('registration', $error->errors());
            }
            $this->travel(3)->seconds();
            $this->assertSame(0, $service->options()[0]['available']);
        } finally {
            $this->travelBack();
            DB::disableQueryLog();
            Cache::forget('registration:public-options:v1');
            $this->app['env'] = 'testing';
        }
    }
}
