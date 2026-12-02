<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

final class RolePolicy extends BasePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'identity.role.view');
    }

    public function view(User $actor, Role $record): bool
    {
        return $this->allows($actor, 'identity.role.view', $record);
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, 'identity.role.create');
    }

    public function update(User $actor, Role $record): bool
    {
        return $this->allows($actor, 'identity.role.update', $record);
    }

    public function delete(User $actor, Role $record): bool
    {
        return $this->allows($actor, 'identity.role.delete', $record);
    }

    public function reset(User $actor, Role $record): bool
    {
        return $this->allows($actor, 'identity.role.update', $record);
    }
}
