<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

final class AccountantOfBranch extends RoleSlugResolver
{
    public function key(): string
    {
        return 'accountant_of_branch';
    }

    protected function roleSlug(): string
    {
        return 'accountant';
    }
}
