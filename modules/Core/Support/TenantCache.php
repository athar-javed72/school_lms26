<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Modules\Core\Tenancy\TenantContext;

final class TenantCache
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CacheFactory $cache,
        private readonly ?string $storeName = null,
    ) {}

    public function store(?string $name = null): self
    {
        return new self($this->context, $this->cache, $name);
    }

    public function key(string $key): string
    {
        $organizationId = $this->context->requireOrganization();
        $normalized = ltrim($key, ':');

        return "org:{$organizationId}:{$normalized}";
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->repository()->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return $this->repository()->put($this->key($key), $value, $ttl);
    }

    public function forever(string $key, mixed $value): bool
    {
        return $this->repository()->forever($this->key($key), $value);
    }

    public function has(string $key): bool
    {
        return $this->repository()->has($this->key($key));
    }

    public function forget(string $key): bool
    {
        return $this->repository()->forget($this->key($key));
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        return $this->repository()->remember($this->key($key), $ttl, $callback);
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function rememberForever(string $key, Closure $callback): mixed
    {
        return $this->repository()->rememberForever($this->key($key), $callback);
    }

    public function increment(string $key, int $value = 1): int|bool
    {
        return $this->repository()->increment($this->key($key), $value);
    }

    public function decrement(string $key, int $value = 1): int|bool
    {
        return $this->repository()->decrement($this->key($key), $value);
    }

    private function repository(): Repository
    {
        return $this->cache->store($this->storeName);
    }
}
