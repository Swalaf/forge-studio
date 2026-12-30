<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomePageCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_reads_each_cached_value_from_the_database_once(): void
    {
        config(['cache.default' => 'database']);
        $this->seed();
        $this->get('/')->assertOk();
        $this->app->forgetScopedInstances();

        DB::enableQueryLog();
        $this->get('/')->assertOk();

        $reads = collect(DB::getQueryLog())
            ->filter(fn (array $query) => str_starts_with($query['query'], 'select * from "cache"'))
            ->map(fn (array $query) => json_encode($query['bindings']));

        $this->assertNotEmpty($reads);
        $this->assertSame([], $reads->duplicates()->values()->all());
    }
}
