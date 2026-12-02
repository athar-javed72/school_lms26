<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __("platform::enums.subscription_status.{$this->value}");
    }
}
