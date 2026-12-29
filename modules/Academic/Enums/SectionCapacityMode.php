<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum SectionCapacityMode: string
{
    case Warning = 'warning';
    case Hard = 'hard';

    public function label(): string
    {
        return __('academic::enums.section_capacity_mode.'.$this->value);
    }
}
