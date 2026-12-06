<?php

declare(strict_types=1);

namespace Modules\Approval\Enums;

enum ApprovalActionType: string
{
    case Submitted = 'submitted';
    case Resubmitted = 'resubmitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Returned = 'returned';
    case Withdrawn = 'withdrawn';
    case Escalated = 'escalated';
    case Commented = 'commented';
    case Applied = 'applied';
    case ApplyFailed = 'apply_failed';

    public function label(): string
    {
        return __("approval::enums.action_type.{$this->value}");
    }
}
