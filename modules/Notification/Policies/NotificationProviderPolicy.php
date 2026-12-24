<?php

declare(strict_types=1);

namespace Modules\Notification\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Notification\Models\NotificationProvider;

final class NotificationProviderPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.provider.view');
    }

    public function view(Authenticatable $actor, NotificationProvider $record): bool
    {
        return $this->allows($actor, 'notification.provider.view', $record);
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.provider.create');
    }

    public function update(Authenticatable $actor, NotificationProvider $record): bool
    {
        return $this->allows($actor, 'notification.provider.update', $record);
    }

    public function delete(Authenticatable $actor, NotificationProvider $record): bool
    {
        return $this->allows($actor, 'notification.provider.delete', $record);
    }

    public function test(Authenticatable $actor, NotificationProvider $record): bool
    {
        return $this->allows($actor, 'notification.provider.manage', $record);
    }
}
