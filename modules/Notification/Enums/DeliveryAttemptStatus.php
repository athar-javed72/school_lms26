<?php

declare(strict_types=1);

namespace Modules\Notification\Enums;

enum DeliveryAttemptStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return __("notification::enums.delivery_attempt_status.{$this->value}");
    }
}
