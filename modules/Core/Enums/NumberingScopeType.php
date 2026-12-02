<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum NumberingScopeType: string
{
    case Organization = 'organization';
    case Institution = 'institution';
    case Branch = 'branch';

    public function label(): string
    {
        return __("core::enums.numbering_scope_type.{$this->value}");
    }
}
