<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Tenancy;

interface TenantResolver
{
    public function resolveByHost(string $host): ?ResolvedTenant;

    public function invalidateHost(string $host): void;

    public function invalidateForOrganization(int $organizationId): void;
}
