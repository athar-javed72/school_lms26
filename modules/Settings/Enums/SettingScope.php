<?php

declare(strict_types=1);

namespace Modules\Settings\Enums;

enum SettingScope: string
{
    case Organization = 'organization';
    case Institution = 'institution';
    case Branch = 'branch';

    public function label(): string
    {
        return __("settings::screens.scopes.{$this->value}");
    }
}
