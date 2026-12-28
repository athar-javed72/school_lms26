<?php

declare(strict_types=1);

namespace Modules\Core\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\VisibilityLevel;

/**
 * Fail-closed default until Identity binds PermissionResolver.
 */
final class DenyAllPermissionChecker implements PermissionChecker
{
    public function can(
        Authenticatable $user,
        string $key,
        ?int $branchId = null,
        ?object $record = null,
    ): bool {
        unset($user, $key, $branchId, $record);

        return false;
    }

    public function visibility(
        Authenticatable $user,
        string $key,
        ?int $branchId = null,
    ): ?VisibilityLevel {
        unset($user, $key, $branchId);

        return null;
    }

    /**
     * @return list<int>
     */
    public function grantedInstitutionIds(
        Authenticatable $user,
        string $key,
        bool $includeAssignedAndOwn = false,
    ): array {
        unset($user, $key, $includeAssignedAndOwn);

        return [];
    }
}
