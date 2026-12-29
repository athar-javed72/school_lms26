<?php

declare(strict_types=1);

namespace Modules\Academic\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class SessionClosed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $organizationId,
        public int $institutionId,
        public int $sessionId,
        public string $sessionUuid,
        public string $track,
        public string $name,
        public int $actorUserId,
        public int $periodLocksApplied,
    ) {}
}
