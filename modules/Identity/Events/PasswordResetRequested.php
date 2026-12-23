<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Registry anchor for identity.password_reset; delivered through OtpDelivery by event key and never fired.
 */
final class PasswordResetRequested
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly ?int $userId = null,
    ) {}
}
