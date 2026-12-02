<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

enum InstitutionType: string
{
    case School = 'school';
    case College = 'college';
    case SchoolAndCollege = 'school_and_college';

    public function label(): string
    {
        return __("organization::enums.institution_type.{$this->value}");
    }
}
