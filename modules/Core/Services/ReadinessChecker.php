<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Jobs\HealthCheckProbeJob;
use RuntimeException;
use Throwable;

final class ReadinessChecker
{
    public function __construct(
        private readonly Container $container,
        private readonly DatabaseManager $db,
        private readonly CacheFactory $cache,
        private readonly QueueFactory $queue,
        private readonly FilesystemFactory $filesystems,
        private readonly HttpFactory $http,
    ) {}

    /**
     * @return array{
     *     healthy: bool,
     *     payload: array{
     *         status: string,
     *         php_version: string,
     *         laravel_version: string,
     *         timestamp: string,
     *         checks: array<string, array<string, mixed>>,
     *     }
     * }
     */
    public function check(int $queueTimeoutSeconds = 5): array
    {
        $checks = [
            'mysql' => $this->checkMysql(),
            'redis_cache' => $this->checkRedis('cache'),
            'redis_queue' => $this->checkRedis('queue'),
            'queue_round_trip' => $this->checkQueueRoundTrip($queueTimeoutSeconds),
            'gotenberg' => $this->checkGotenberg(),
            'private_disk' => $this->checkPrivateDisk(),
        ];

        $healthy = true;
        foreach ($checks as $check) {
            if ($check['status'] !== 'ok') {
                $healthy = false;
                break;
            }
        }

        return [
            'healthy' => $healthy,
            'payload' => [
                'status' => $healthy ? 'ok' : 'fail',
                'php_version' => PHP_VERSION,
                'laravel_version' => $this->container->make('app')->version(),
                'timestamp' => Carbon::now('UTC')->toIso8601String(),
                'checks' => $checks,
            ],
        ];
    }

    /**
     * @return array{status: string, latency_ms: float, error?: string}
     */
    public function checkQueueRoundTrip(int $timeoutSeconds = 5, string $queueName = 'default'): array
    {
        $start = hrtime(true);
        $cacheStore = $this->cache->store();
        $probeKey = 'health:queue_probe:'.(string) Str::ulid();

        try {
            $cacheStore->forget($probeKey);

            $connectionName = (string) config('queue.default', 'sync');
            $this->queue->connection($connectionName)->pushOn(
                $queueName,
                new HealthCheckProbeJob($probeKey),
            );

            $deadlineNs = hrtime(true) + (max(1, $timeoutSeconds) * 1_000_000_000);
            $matched = false;

            while (hrtime(true) <= $deadlineNs) {
                if ($cacheStore->get($probeKey) === 'ok') {
                    $matched = true;
                    break;
                }

                usleep(50_000);
            }

            if (! $matched) {
                throw new RuntimeException("Queue round trip timed out after {$timeoutSeconds}s on queue [{$queueName}].");
            }

            return [
                'status' => 'ok',
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable $e) {
            return $this->failure($start, $e);
        } finally {
            try {
                $cacheStore->forget($probeKey);
            } catch (Throwable) {
                // Best-effort cleanup of probe key.
            }
        }
    }

    /**
     * @return array{status: string, latency_ms: float, error?: string}
     */
    private function checkMysql(): array
    {
        $start = hrtime(true);

        try {
            $connectionName = (string) config('database.default', 'mysql');
            $this->db->connection($connectionName)->select('SELECT 1');

            return [
                'status' => 'ok',
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable $e) {
            return $this->failure($start, $e);
        }
    }

    /**
     * @return array{status: string, latency_ms: float, error?: string}
     */
    private function checkRedis(string $connectionName): array
    {
        $start = hrtime(true);

        try {
            /** @var RedisFactory $redis */
            $redis = $this->container->make(RedisFactory::class);
            $connection = $redis->connection($connectionName);
            $pong = $connection->command('ping');

            $normalized = is_bool($pong)
                ? ($pong ? 'PONG' : '')
                : strtoupper(trim((string) $pong, "+ \t\n\r\0\x0B"));

            if ($normalized !== 'PONG') {
                throw new RuntimeException("Unexpected Redis ping response for [{$connectionName}].");
            }

            return [
                'status' => 'ok',
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable $e) {
            return $this->failure($start, $e);
        }
    }

    /**
     * @return array{status: string, latency_ms: float, error?: string}
     */
    private function checkGotenberg(): array
    {
        $start = hrtime(true);

        try {
            $baseUrl = rtrim((string) config('pdf.gotenberg_url', 'http://gotenberg:3000'), '/');
            $connectTimeout = max(1, (int) config('pdf.connect_timeout', 5));
            $requestTimeout = max(1, min(10, (int) config('pdf.request_timeout', 30)));

            $response = $this->http
                ->connectTimeout($connectTimeout)
                ->timeout($requestTimeout)
                ->get("{$baseUrl}/health");

            if (! $response->successful()) {
                throw new RuntimeException("Gotenberg health returned HTTP {$response->status()}.");
            }

            return [
                'status' => 'ok',
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable $e) {
            return $this->failure($start, $e);
        }
    }

    /**
     * @return array{status: string, latency_ms: float, error?: string}
     */
    private function checkPrivateDisk(): array
    {
        $start = hrtime(true);
        $disk = $this->filesystems->disk('private');
        $probePath = 'health-probes/'.(string) Str::ulid().'.txt';

        try {
            $written = $disk->put($probePath, 'ok');
            if ($written !== true) {
                throw new RuntimeException('Failed to write health probe to private disk.');
            }

            $readBack = $disk->get($probePath);
            if ($readBack !== 'ok') {
                throw new RuntimeException('Health probe read-back mismatch on private disk.');
            }

            $deleted = $disk->delete($probePath);
            if ($deleted !== true) {
                throw new RuntimeException('Failed to delete health probe on private disk.');
            }

            return [
                'status' => 'ok',
                'latency_ms' => $this->elapsedMs($start),
            ];
        } catch (Throwable $e) {
            return $this->failure($start, $e);
        } finally {
            try {
                if ($disk->exists($probePath)) {
                    $disk->delete($probePath);
                }
            } catch (Throwable) {
                // Best-effort cleanup of probe file.
            }
        }
    }

    private function elapsedMs(int $startHrTime): float
    {
        return round((hrtime(true) - $startHrTime) / 1_000_000.0, 2);
    }

    /**
     * @return array{status: string, latency_ms: float, error: string}
     */
    private function failure(int $startHrTime, Throwable $e): array
    {
        return [
            'status' => 'fail',
            'latency_ms' => $this->elapsedMs($startHrTime),
            'error' => class_basename($e),
        ];
    }
}
