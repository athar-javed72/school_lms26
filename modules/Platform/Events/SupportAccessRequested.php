<?php

declare(strict_types=1);

namespace Modules\Platform\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when platform support asks for access to an organization user's account.
 */
final class SupportAccessRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $grantId,
        public readonly int $organizationId,
        public readonly int $targetUserId,
        public readonly int $durationHours,
    ) {}

    /**
     * @return array<string, int>
     */
    public function notificationPayload(): array
    {
        return ['hours' => $this->durationHours];
    }

    /**
     * @return array{type: string, id: int}
     */
    public function notificationSource(): array
    {
        return ['type' => 'support_access_grant', 'id' => $this->grantId];
    }
}
