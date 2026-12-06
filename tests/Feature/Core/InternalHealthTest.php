<?php

declare(strict_types=1);

use Illuminate\Contracts\Redis\Connection;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Support\Facades\Http;

function bindFakeHealthyRedis(object $app): void
{
    $fakeFactory = new class implements RedisFactory
    {
        public function connection($name = null): Connection
        {
            return new class implements Connection
            {
                public function subscribe($channels, Closure $callback): void {}

                public function psubscribe($channels, Closure $callback): void {}

                public function command($method, array $parameters = []): mixed
                {
                    if (strtolower((string) $method) === 'ping') {
                        return 'PONG';
                    }

                    return null;
                }
            };
        }
    };

    $app->instance('redis', $fakeFactory);
    $app->instance(RedisFactory::class, $fakeFactory);
}

function bindFailingRedis(object $app): void
{
    $failingFactory = new class implements RedisFactory
    {
        public function connection($name = null): Connection
        {
            throw new RuntimeException('Simulated Redis connection failure');
        }
    };

    $app->instance('redis', $failingFactory);
    $app->instance(RedisFactory::class, $failingFactory);
}

it('returns 404 on /internal/health/ready for external IP addresses', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get('/internal/health/ready')
        ->assertNotFound();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->getJson('/internal/health/ready')
        ->assertNotFound()
        ->assertJsonPath('code', 'core.not_found');
});

it('returns 200 with all checks passing and php_version from an internal IP', function (): void {
    $gotenbergUrl = rtrim((string) config('pdf.gotenberg_url', 'http://gotenberg:3000'), '/');

    Http::fake([
        "{$gotenbergUrl}/health" => Http::response(['status' => 'up'], 200),
    ]);

    if (! extension_loaded('redis')) {
        bindFakeHealthyRedis($this->app);
    }

    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.12'])
        ->getJson('/internal/health/ready');

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('php_version', PHP_VERSION)
        ->assertJsonPath('laravel_version', app()->version())
        ->assertJsonPath('checks.mysql.status', 'ok')
        ->assertJsonPath('checks.redis_cache.status', 'ok')
        ->assertJsonPath('checks.redis_queue.status', 'ok')
        ->assertJsonPath('checks.queue_round_trip.status', 'ok')
        ->assertJsonPath('checks.gotenberg.status', 'ok')
        ->assertJsonPath('checks.private_disk.status', 'ok');
});

it('returns 503 when Redis is unavailable', function (): void {
    $gotenbergUrl = rtrim((string) config('pdf.gotenberg_url', 'http://gotenberg:3000'), '/');

    Http::fake([
        "{$gotenbergUrl}/health" => Http::response(['status' => 'up'], 200),
    ]);

    bindFailingRedis($this->app);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.50'])
        ->getJson('/internal/health/ready');

    $response->assertStatus(503)
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('php_version', PHP_VERSION)
        ->assertJsonPath('laravel_version', app()->version())
        ->assertJsonPath('checks.mysql.status', 'ok')
        ->assertJsonPath('checks.redis_cache.status', 'fail')
        ->assertJsonPath('checks.redis_queue.status', 'fail')
        ->assertJsonPath('checks.gotenberg.status', 'ok')
        ->assertJsonPath('checks.private_disk.status', 'ok');
});
