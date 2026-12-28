<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum AcademicTrack: string
{
    case National = 'national';
    case Cambridge = 'cambridge';
    case Common = 'common';

    public function label(): string
    {
        return __("academic::enums.academic_track.{$this->value}");
    }
}
