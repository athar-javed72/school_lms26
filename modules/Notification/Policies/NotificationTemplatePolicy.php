<?php

declare(strict_types=1);

namespace Modules\Notification\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;

/**
 * Templates are organization overrides of registry defaults, so abilities are class-level:
 * an event can be edited before any organization row exists.
 */
final class NotificationTemplatePolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.template.view');
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.template.create');
    }

    public function update(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.template.update');
    }

    public function delete(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.template.delete');
    }
}
