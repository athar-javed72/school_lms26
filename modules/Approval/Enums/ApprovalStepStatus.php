<?php

declare(strict_types=1);

namespace Modules\Approval\Enums;

enum ApprovalStepStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Returned = 'returned';
    case Skipped = 'skipped';
    case Escalated = 'escalated';

    public function label(): string
    {
        return __("approval::enums.step_status.{$this->value}");
    }
}
