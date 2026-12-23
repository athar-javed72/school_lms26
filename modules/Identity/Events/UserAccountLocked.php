<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Registry anchor for identity.account_locked. The lockout notice is raised by AuthenticateUser
 * through OtpDelivery (LOCKOUT sentinel) and dispatched by event key; this event is never fired.
 */
final class UserAccountLocked
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $userId,
        public readonly int $minutes = 15,
    ) {}
}
