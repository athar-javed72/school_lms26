<?php

declare(strict_types=1);

namespace Modules\Approval\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Approval\Concerns\DescribesRequestForNotifications;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;

final class ApprovalStepDecided implements ShouldDispatchAfterCommit
{
    use DescribesRequestForNotifications;
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly ApprovalRequest $request,
        public readonly ApprovalRequestStep $step,
        public readonly ApprovalActionType $decision,
        public readonly int $actorUserId,
    ) {}
}
