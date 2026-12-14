<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

final class VicePrincipalOfBranch extends RoleSlugResolver
{
    public function key(): string
    {
        return 'vice_principal_of_branch';
    }

    protected function roleSlug(): string
    {
        return 'vice_principal';
    }
}
