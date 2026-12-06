<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

final class Owner extends RoleSlugResolver
{
    public function key(): string
    {
        return 'owner';
    }

    protected function roleSlug(): string
    {
        return 'org_owner';
    }
}
