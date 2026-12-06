<?php

declare(strict_types=1);

namespace Modules\Approval\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Identity\Models\User;

final class ApprovalDigestDue implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<int>  $pendingRequestIds
     */
    public function __construct(
        public readonly User $approver,
        public readonly array $pendingRequestIds,
        public readonly int $organizationId,
    ) {}
}
