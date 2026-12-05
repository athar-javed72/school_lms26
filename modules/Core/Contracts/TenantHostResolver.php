<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface TenantHostResolver
{
    public function primaryHost(int $organizationId): ?string;
}
