<?php

declare(strict_types=1);

namespace Modules\Notification\Services\Resolvers;

use Modules\Identity\Models\User;
use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Services\EventInspector;

/**
 * The subject user of the event: context user_id, or the event's user / approver / userId / targetUserId.
 */
final class UserRecipientResolver implements RecipientResolver
{
    public function __construct(
        private readonly EventInspector $inspector,
    ) {}

    public function key(): string
    {
        return 'user';
    }

    public function resolve(object $event, array $context): array
    {
        $userId = $context['user_id'] ?? null;
        $userId = is_numeric($userId) && (int) $userId > 0 ? (int) $userId : $this->inspector->userId($event);

        if ($userId === null) {
            return [];
        }

        /** @var User|null $user */
        $user = User::query()->whereKey($userId)->whereNull('deactivated_at')->first();

        return $user !== null ? [ResolvedRecipient::fromUser($user)] : [];
    }
}
