<?php

declare(strict_types=1);

namespace Modules\Approval\Enums;

enum ApprovalAssigneeStatus: string
{
    case Pending = 'pending';
    case Acted = 'acted';
    case Superseded = 'superseded';

    public function label(): string
    {
        return __("approval::enums.assignee_status.{$this->value}");
    }
}
