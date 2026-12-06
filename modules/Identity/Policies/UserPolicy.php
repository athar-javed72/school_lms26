<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Identity\Models\User;

final class UserPolicy extends BasePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'identity.user.view');
    }

    public function view(User $actor, User $record): bool
    {
        return $this->allows($actor, 'identity.user.view', $record);
    }

    public function viewSelf(User $actor, User $record): bool
    {
        return (int) $actor->getAuthIdentifier() === (int) $record->getAuthIdentifier();
    }

    public function create(User $actor): bool
    {
        return $this->allows($actor, 'identity.user.create');
    }

    public function update(User $actor, User $record): bool
    {
        return $this->allows($actor, 'identity.user.update', $record);
    }

    public function delete(User $actor, User $record): bool
    {
        return $this->allows($actor, 'identity.user.delete', $record);
    }

    public function manage(User $actor, User $record): bool
    {
        return $this->allows($actor, 'identity.user.manage', $record);
    }

    public function viewEffectivePermissions(User $actor, User $record): bool
    {
        return $this->allows($actor, 'identity.effective_permission.view', $record);
    }

    public function manageSessions(User $actor): bool
    {
        return $this->allows($actor, 'identity.session.manage');
    }

    public function viewTrustedDevices(User $actor): bool
    {
        return $this->allows($actor, 'identity.trusted_device.view');
    }
}
