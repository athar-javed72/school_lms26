<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

enum BranchStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return __("organization::enums.branch_status.{$this->value}");
    }
}
