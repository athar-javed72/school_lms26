<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Registry anchor for identity.new_device. NotifyNewDeviceLogin raises the notice through
 * OtpDelivery (NEW-DEVICE sentinel), dispatched by event key; this event is never fired.
 */
final class NewDeviceSignInDetected
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $userId,
    ) {}
}
