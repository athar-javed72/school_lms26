<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;

final class UserPermissionOverridePolicy extends BasePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'identity.permission_override.view');
    }

    public function create(User $actor, ?User $target = null): bool
    {
        return $this->allows($actor, 'identity.permission_override.create', $target);
    }

    public function delete(User $actor, UserPermissionOverride $record): bool
    {
        return $this->allows($actor, 'identity.permission_override.delete', $record);
    }
}
