<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

enum SupportAccessStatus: string
{
    case Requested = 'requested';
    case Granted = 'granted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function label(): string
    {
        return __("platform::enums.support_access_status.{$this->value}");
    }
}
