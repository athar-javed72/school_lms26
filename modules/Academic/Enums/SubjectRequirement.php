<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum SubjectRequirement: string
{
    case Compulsory = 'compulsory';
    case Elective = 'elective';

    public function label(): string
    {
        return __("academic::enums.subject_requirement.{$this->value}");
    }
}
