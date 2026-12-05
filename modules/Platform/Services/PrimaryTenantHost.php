<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Modules\Core\Contracts\TenantHostResolver;
use Modules\Platform\Models\OrganizationDomain;

final class PrimaryTenantHost implements TenantHostResolver
{
    public function primaryHost(int $organizationId): ?string
    {
        $domain = OrganizationDomain::query()
            ->where('organization_id', $organizationId)
            ->where('is_primary', true)
            ->value('domain');

        return is_string($domain) && $domain !== '' ? $domain : null;
    }
}
