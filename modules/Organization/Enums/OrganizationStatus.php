<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

enum OrganizationStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return __("organization::enums.organization_status.{$this->value}");
    }
}
