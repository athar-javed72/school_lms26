<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

final class HrManagerOfBranch extends RoleSlugResolver
{
    public function key(): string
    {
        return 'hr_manager_of_branch';
    }

    protected function roleSlug(): string
    {
        return 'hr_manager';
    }
}
