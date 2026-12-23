<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Notification\Queries\NotificationCentreQuery;

/**
 * SCR-NTF-001: marks one in-app notification, or all of them, as read for the signed-in user.
 * Only the user's own rows are touched; an unknown id is a no-op.
 */
final class MarkNotificationsRead
{
    public function __construct(
        private readonly NotificationCentreQuery $centre,
    ) {}

    public function execute(User $user, ?string $notificationId = null): int
    {
        return DB::transaction(function () use ($user, $notificationId): int {
            $query = $this->centre->forUser($user)->whereNull('read_at');

            if ($notificationId !== null) {
                $query->whereKey($notificationId);
            }

            return $query->update(['read_at' => now(), 'updated_at' => now()]);
        });
    }
}
