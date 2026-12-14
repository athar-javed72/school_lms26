<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

use Modules\Approval\Contracts\ApproverResolver;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Identity\Models\User;

final class UserResolver implements ApproverResolver
{
    public function key(): string
    {
        return 'user';
    }

    public function resolve(ApprovalRequest $request, ApprovalRequestStep $step): array
    {
        $userId = $step->resolver_config['user_id'] ?? null;
        if (! is_numeric($userId)) {
            return [];
        }

        /** @var User|null $user */
        $user = User::query()
            ->whereKey((int) $userId)
            ->whereNull('deactivated_at')
            ->first();

        return $user !== null ? [$user] : [];
    }
}
