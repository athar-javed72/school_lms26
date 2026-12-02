<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum ScopeType: string
{
    case Organization = 'organization';
    case Institution = 'institution';
    case Branch = 'branch';

    public function maxVisibility(): VisibilityLevel
    {
        return match ($this) {
            self::Organization => VisibilityLevel::Organization,
            self::Institution => VisibilityLevel::Institution,
            self::Branch => VisibilityLevel::Branch,
        };
    }

    public function label(): string
    {
        return __('core::enums.scope_type.'.$this->value);
    }
}
