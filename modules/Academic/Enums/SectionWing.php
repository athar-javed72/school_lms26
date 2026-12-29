<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum SectionWing: string
{
    case Boys = 'boys';
    case Girls = 'girls';
    case Combined = 'combined';

    public function label(): string
    {
        return __('academic::enums.section_wing.'.$this->value);
    }
}
