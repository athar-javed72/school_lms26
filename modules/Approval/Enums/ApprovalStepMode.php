<?php

declare(strict_types=1);

namespace Modules\Approval\Enums;

enum ApprovalStepMode: string
{
    case Any = 'any';
    case All = 'all';

    public function label(): string
    {
        return __("approval::enums.step_mode.{$this->value}");
    }
}
