<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum OtpChannel: string
{
    case Email = 'email';
    case Sms = 'sms';

    public function label(): string
    {
        return __("identity::enums.otp_channel.{$this->value}");
    }
}
