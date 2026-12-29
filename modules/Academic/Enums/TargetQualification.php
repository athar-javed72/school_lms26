<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum TargetQualification: string
{
    case AsOnly = 'as_only';
    case ALevel = 'a_level';

    public function label(): string
    {
        return __("academic::enums.target_qualification.{$this->value}");
    }
}
