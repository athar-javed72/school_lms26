<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

final class OrgAdmin extends RoleSlugResolver
{
    public function key(): string
    {
        return 'org_admin';
    }

    protected function roleSlug(): string
    {
        return 'org_admin';
    }
}
