<?php

declare(strict_types=1);

namespace Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Registry anchor for platform.owner_invitation. The invitation code is issued by OtpService
 * (Activation purpose) and delivered through OtpDelivery by event key; this event is never fired.
 */
final class OwnerInvitationIssued
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $userId,
    ) {}
}
