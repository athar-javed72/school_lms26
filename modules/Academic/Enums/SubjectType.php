<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum SubjectType: string
{
    case Theory = 'theory';
    case Practical = 'practical';
    case TheoryPractical = 'theory_practical';

    public function label(): string
    {
        return __("academic::enums.subject_type.{$this->value}");
    }
}
