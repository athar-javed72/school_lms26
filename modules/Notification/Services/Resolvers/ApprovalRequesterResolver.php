<?php

declare(strict_types=1);

namespace Modules\Notification\Services\Resolvers;

use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\User;
use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Queries\ApprovalRecipientQuery;

/**
 * The user who submitted the approval request carried by the event's public "request" property.
 */
final class ApprovalRequesterResolver implements RecipientResolver
{
    public function __construct(
        private readonly ApprovalRecipientQuery $query,
    ) {}

    public function key(): string
    {
        return 'approval_requester';
    }

    public function resolve(object $event, array $context): array
    {
        $organizationId = $context['organization_id'] ?? null;
        if (! is_int($organizationId)) {
            return [];
        }

        $requesterId = null;
        $request = get_object_vars($event)['request'] ?? null;
        if ($request instanceof Model) {
            $value = $request->getAttributes()['requester_user_id'] ?? null;
            $requesterId = is_numeric($value) ? (int) $value : null;
        }

        if ($requesterId === null) {
            $requestId = self::requestId($event);
            $requesterId = $requestId !== null ? $this->query->requesterUserId($organizationId, $requestId) : null;
        }

        if ($requesterId === null) {
            return [];
        }

        /** @var User|null $user */
        $user = User::query()->whereKey($requesterId)->whereNull('deactivated_at')->first();

        return $user !== null ? [ResolvedRecipient::fromUser($user)] : [];
    }

    public static function requestId(object $event): ?int
    {
        $vars = get_object_vars($event);

        $request = $vars['request'] ?? null;
        if ($request instanceof Model) {
            $key = $request->getKey();

            return is_numeric($key) ? (int) $key : null;
        }

        $id = $vars['approvalRequestId'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }
}
