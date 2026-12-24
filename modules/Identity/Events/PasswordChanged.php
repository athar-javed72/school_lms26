<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Registry anchor for identity.password_changed. ApplyPasswordChangeSideEffects raises the notice
 * through OtpDelivery (PasswordChanged purpose), dispatched by event key; this event is never fired.
 */
final class PasswordChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $userId,
    ) {}
}
