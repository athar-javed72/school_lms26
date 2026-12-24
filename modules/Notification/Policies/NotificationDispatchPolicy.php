<?php

declare(strict_types=1);

namespace Modules\Notification\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Models\NotificationDispatch;

/**
 * Delivery log (SCR-NTF-008) and broadcasts (SCR-NTF-009); a broadcast is a set of dispatch rows.
 */
final class NotificationDispatchPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.delivery_log.view');
    }

    public function view(Authenticatable $actor, NotificationDispatch $record): bool
    {
        return $this->allows($actor, 'notification.delivery_log.view', $record);
    }

    /**
     * D05 has no separate resend key; resending is limited to the admin tier that may also export the log.
     */
    public function resend(Authenticatable $actor, NotificationDispatch $record): bool
    {
        return $record->status === DispatchStatus::Failed
            && $this->allows($actor, 'notification.delivery_log.view', $record)
            && $this->allows($actor, 'notification.delivery_log.export', $record);
    }

    public function export(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.delivery_log.export');
    }

    public function createBroadcast(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.broadcast.create');
    }

    public function publishBroadcast(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'notification.broadcast.create')
            && $this->allows($actor, 'notification.broadcast.publish');
    }
}
