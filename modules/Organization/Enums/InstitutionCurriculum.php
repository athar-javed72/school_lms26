<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

enum InstitutionCurriculum: string
{
    case National = 'national';
    case Cambridge = 'cambridge';
    case Dual = 'dual';

    public function label(): string
    {
        return __("organization::enums.institution_curriculum.{$this->value}");
    }
}
