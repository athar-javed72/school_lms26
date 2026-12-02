<?php

declare(strict_types=1);

namespace Modules\Core\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Contracts\Authorization\BranchAccessResolver;
use Modules\Core\Enums\ScopeType;

/**
 * Fail-closed default until Identity binds the real resolver.
 */
final class EmptyBranchAccessResolver implements BranchAccessResolver
{
    public function allowedBranchIds(Authenticatable $user): array
    {
        unset($user);

        return [];
    }

    public function allowedInstitutionIds(Authenticatable $user): array
    {
        unset($user);

        return [];
    }

    public function widestScopeType(Authenticatable $user): ?ScopeType
    {
        unset($user);

        return null;
    }
}
