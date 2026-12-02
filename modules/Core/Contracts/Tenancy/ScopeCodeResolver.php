<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Tenancy;

use Modules\Core\Enums\NumberingScopeType;

interface ScopeCodeResolver
{
    /**
     * Resolve human-readable scope codes and organization numbering calendar settings.
     *
     * @return array{
     *     org: string,
     *     inst: string,
     *     branch: string,
     *     fiscal_year_start_month: int,
     *     timezone: string
     * }
     */
    public function resolve(int $organizationId, NumberingScopeType $scopeType, int $scopeId): array;
}
