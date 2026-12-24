<?php

declare(strict_types=1);

namespace Modules\Notification\Services\Resolvers;

use Modules\Identity\Models\User;
use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Queries\ApprovalRecipientQuery;

/**
 * Pending assignees of the approval request's current step. Reads the request from the event's
 * public "request" property (duck typed: id and organization_id attributes).
 */
final class ApprovalStepAssigneesResolver implements RecipientResolver
{
    public function __construct(
        private readonly ApprovalRecipientQuery $query,
    ) {}

    public function key(): string
    {
        return 'approval_step_assignees';
    }

    public function resolve(object $event, array $context): array
    {
        $requestId = ApprovalRequesterResolver::requestId($event);
        $organizationId = $context['organization_id'] ?? null;
        if ($requestId === null || ! is_int($organizationId)) {
            return [];
        }

        $userIds = $this->query->pendingAssigneeUserIds($organizationId, $requestId);
        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->whereNull('deactivated_at')
            ->get()
            ->map(static fn (User $user): ResolvedRecipient => ResolvedRecipient::fromUser($user))
            ->values()
            ->all();
    }
}
