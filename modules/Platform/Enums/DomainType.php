<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

enum DomainType: string
{
    case PlatformSubdomain = 'platform_subdomain';
    case Custom = 'custom';

    public function label(): string
    {
        return __("platform::enums.domain_type.{$this->value}");
    }
}
