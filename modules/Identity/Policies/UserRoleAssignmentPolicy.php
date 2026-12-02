<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;

final class UserRoleAssignmentPolicy extends BasePolicy
{
    public function assign(User $actor, ?User $target = null): bool
    {
        return $this->allows($actor, 'identity.role_assignment.assign', $target);
    }

    public function revoke(User $actor, UserRoleAssignment $record): bool
    {
        return $this->allows($actor, 'identity.role_assignment.assign', $record);
    }
}
