<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Locked = 'locked';

    public function label(): string
    {
        return __("identity::enums.user_status.{$this->value}");
    }
}
