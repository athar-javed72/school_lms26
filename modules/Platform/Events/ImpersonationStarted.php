<?php

declare(strict_types=1);

namespace Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class ImpersonationStarted
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $grantId,
        public readonly int $impersonatorId,
        public readonly int $targetUserId,
        public readonly int $organizationId,
    ) {}
}
