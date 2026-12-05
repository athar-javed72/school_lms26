<?php

declare(strict_types=1);

namespace Modules\Settings\Enums;

enum SettingType: string
{
    case Bool = 'bool';
    case Int = 'int';
    case Decimal = 'decimal';
    case String = 'string';
    case Enum = 'enum';
    case Json = 'json';
    case Color = 'color';
    case File = 'file';

    public function label(): string
    {
        return __("settings::screens.types.{$this->value}");
    }
}
