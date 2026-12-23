<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired by ResetTwoFactor after an administrator clears a user's two-factor secret (identity.two_factor_reset).
 */
final class TwoFactorReset implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly ?int $organizationId,
        public readonly int $userId,
    ) {}

    /**
     * @return array<string, never>
     */
    public function notificationPayload(): array
    {
        return [];
    }

    /**
     * @return array{type: string, id: int}
     */
    public function notificationSource(): array
    {
        return ['type' => 'user', 'id' => $this->userId];
    }
}
