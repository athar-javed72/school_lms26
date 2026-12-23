<?php

declare(strict_types=1);

namespace Modules\Notification\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Identity\Models\User;

/**
 * In-app notifications of one user (SCR-NTF-001). Organization users only see rows of their
 * organization; platform users have no organization filter.
 */
final class NotificationCentreQuery
{
    /**
     * @return Builder<DatabaseNotification>
     */
    public function forUser(User $user): Builder
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', (int) $user->id)
            ->when(
                $user->organization_id !== null,
                static fn (Builder $query) => $query->where('organization_id', (int) $user->organization_id),
            );
    }

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginate(User $user, bool $unreadOnly = false, int $perPage = 25): LengthAwarePaginator
    {
        return $this->forUser($user)
            ->when($unreadOnly, static fn (Builder $query) => $query->whereNull('read_at'))
            ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function unreadCount(User $user): int
    {
        return $this->forUser($user)->whereNull('read_at')->count();
    }
}
