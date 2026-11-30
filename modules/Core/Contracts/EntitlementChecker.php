<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface EntitlementChecker
{
    public function isEnabled(int $organizationId, string $moduleKey): bool;

    /**
     * @return list<string>
     */
    public function enabledModules(int $organizationId): array;
}
