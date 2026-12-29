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
     * Permission keys (view-only) where assigned/own visibility uses the DEC-340 institution rule.
     *
     * @var array<string, true>
     */
    private array $institutionViewKeys = [];

    /**
     * Permission keys (view-only) where assigned visibility shows all rows of allowed branches
     * until P05.1 registers teaching-assignment resolvers.
     *
     * @var array<string, true>
     */
    private array $branchViewKeys = [];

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

    public function allowInstitutionView(string $permissionKey): void
    {
        if ($permissionKey !== '') {
            $this->institutionViewKeys[$permissionKey] = true;
        }
    }

    public function allowsInstitutionView(string $permissionKey): bool
    {
        return isset($this->institutionViewKeys[$permissionKey]);
    }

    public function allowBranchView(string $permissionKey): void
    {
        if ($permissionKey !== '') {
            $this->branchViewKeys[$permissionKey] = true;
        }
    }

    public function allowsBranchView(string $permissionKey): bool
    {
        return isset($this->branchViewKeys[$permissionKey]);
    }
}
