<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum OtpPurpose: string
{
    case Activation = 'activation';
    case PasswordReset = 'password_reset';
    case PasswordChanged = 'password_changed';
    case VerifyMobile = 'verify_mobile';
    case AdmissionVerify = 'admission_verify';
    case TrustedDevice = 'trusted_device';

    public function label(): string
    {
        return __("identity::enums.otp_purpose.{$this->value}");
    }
}
