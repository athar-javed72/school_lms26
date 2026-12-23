<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Registry anchor for identity.otp_code. Codes are delivered through OtpDelivery, which the
 * Notification module dispatches by event key; this event is never fired so a code never sits in an event payload.
 */
final class OtpCodeRequested
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly ?int $userId = null,
    ) {}
}
