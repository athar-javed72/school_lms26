<?php

declare(strict_types=1);

namespace Modules\Core\Support\Authorization;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class AssignedScopeRegistry
{
    /**
     * @var array<string, Closure(Authenticatable, Builder<*>): void>
     */
    private array $resolvers = [];

    /**
     * @param  Closure(Authenticatable, Builder<*>): void  $resolver
     */
    public function register(string $resource, Closure $resolver): void
    {
        if ($resource === '') {
            throw new InvalidArgumentException('Assigned scope resource must not be empty.');
        }

        $this->resolvers[$resource] = $resolver;
    }

    /**
     * @return (Closure(Authenticatable, Builder<*>): void)|null
     */
    public function resolver(string $resource): ?Closure
    {
        return $this->resolvers[$resource] ?? null;
    }

    public function has(string $resource): bool
    {
        return isset($this->resolvers[$resource]);
    }
}
