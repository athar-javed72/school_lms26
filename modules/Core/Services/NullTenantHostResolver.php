<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\TenantHostResolver;

final class NullTenantHostResolver implements TenantHostResolver
{
    public function primaryHost(int $organizationId): ?string
    {
        return null;
    }
}
