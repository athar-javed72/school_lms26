<?php

declare(strict_types=1);

namespace Modules\Approval\Resolvers;

final class PrincipalOfBranch extends RoleSlugResolver
{
    public function key(): string
    {
        return 'principal_of_branch';
    }

    protected function roleSlug(): string
    {
        return 'principal';
    }
}
