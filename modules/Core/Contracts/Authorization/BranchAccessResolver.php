<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Enums\ScopeType;

interface BranchAccessResolver
{
    /**
     * @return list<int>
     */
    public function allowedBranchIds(Authenticatable $user): array;

    /**
     * @return list<int>
     */
    public function allowedInstitutionIds(Authenticatable $user): array;

    public function widestScopeType(Authenticatable $user): ?ScopeType;
}
