<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum EducationStage: string
{
    case PrePrimary = 'pre_primary';
    case Primary = 'primary';
    case Middle = 'middle';
    case Secondary = 'secondary';
    case HigherSecondary = 'higher_secondary';

    public function label(): string
    {
        return __("academic::enums.education_stage.{$this->value}");
    }
}
