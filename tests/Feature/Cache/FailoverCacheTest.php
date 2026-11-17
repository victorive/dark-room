<?php

declare(strict_types=1);

namespace Tests\Feature\Cache;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class FailoverCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_failover_store_prefers_redis_and_falls_back_to_the_database(): void
    {
        $this->assertSame(['redis', 'database'], config('cache.stores.failover.stores'));
        $this->assertSame('phpredis', config('database.redis.client'));
        $this->assertSame(1, config('database.redis.cache.timeout'));
        $this->assertSame(1, config('database.redis.cache.read_timeout'));
        $this->assertSame(1, config('database.redis.cache.max_retries'));
    }

    public function test_the_cache_keeps_working_when_redis_is_unreachable(): void
    {
        if (! extension_loaded('redis')) {
            $this->markTestSkipped('The phpredis extension is not installed.');
        }

        config([
            'cache.default' => 'failover',
            'database.redis.cache.host' => '127.0.0.1',
            'database.redis.cache.port' => 1,
            'database.redis.cache.password' => null,
        ]);

        $store = Cache::store('failover');
        $startedAt = microtime(true);

        $store->put('failover-probe', 'still-here', 60);

        $this->assertSame('still-here', $store->get('failover-probe'));
        $this->assertLessThan(5, microtime(true) - $startedAt, 'The failover to the database took too long.');
    }
}
