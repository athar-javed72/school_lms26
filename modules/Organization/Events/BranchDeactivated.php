<?php

declare(strict_types=1);

namespace Modules\Organization\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class BranchDeactivated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $branchId,
        public readonly string $branchUuid,
        public readonly int $organizationId,
    ) {}
}
