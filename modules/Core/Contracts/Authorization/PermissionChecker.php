<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Enums\VisibilityLevel;

interface PermissionChecker
{
    public function can(
        Authenticatable $user,
        string $key,
        ?int $branchId = null,
        ?object $record = null,
    ): bool;

    public function visibility(
        Authenticatable $user,
        string $key,
        ?int $branchId = null,
    ): ?VisibilityLevel;

    /**
     * Resolve institutions covered by a grant for $key under DEC-340.
     *
     * Returns null for an organization-scope grant (all institutions in the organization),
     * a list of institution IDs for institution/branch-scope grants, or [] for no access.
     *
     * @return list<int>|null
     */
    public function grantedInstitutionIds(
        Authenticatable $user,
        string $key,
        bool $includeAssignedAndOwn = false,
    ): ?array;
}
