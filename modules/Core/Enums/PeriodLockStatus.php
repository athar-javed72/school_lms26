<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum PeriodLockStatus: string
{
    case Locked = 'locked';
    case Unlocked = 'unlocked';

    public function label(): string
    {
        return __("core::enums.period_lock_status.{$this->value}");
    }
}
