<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

enum AnnouncementAudience: string
{
    case All = 'all';
    case Plan = 'plan';

    public function label(): string
    {
        return __("platform::enums.announcement_audience.{$this->value}");
    }
}
