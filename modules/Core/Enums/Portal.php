<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum Portal: string
{
    case Platform = 'platform';
    case App = 'app';
    case Guardian = 'guardian';
    case Student = 'student';

    public function label(): string
    {
        return __('core::enums.portal.'.$this->value);
    }
}
