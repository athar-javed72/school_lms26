<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum PermissionOverrideEffect: string
{
    case Grant = 'grant';
    case Deny = 'deny';

    public function label(): string
    {
        return __('identity::enums.permission_override_effect.'.$this->value);
    }
}
