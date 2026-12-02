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
}
