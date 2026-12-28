<?php

declare(strict_types=1);

namespace Modules\Academic\Enums;

enum SessionStatus: string
{
    case Planning = 'planning';
    case Active = 'active';
    case Closing = 'closing';
    case Closed = 'closed';

    public function label(): string
    {
        return __("academic::enums.session_status.{$this->value}");
    }
}
