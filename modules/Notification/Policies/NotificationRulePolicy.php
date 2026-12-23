<?php

declare(strict_types=1);

namespace Modules\Notification\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;

/**
 * Rules override registry defaults per organization, so abilities are class-level.
 */
final class NotificationRulePolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.rule.view');
    }

    public function update(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.rule.update');
    }
}
