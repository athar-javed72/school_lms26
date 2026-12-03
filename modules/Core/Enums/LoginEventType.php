<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum LoginEventType: string
{
    case LoginSucceeded = 'login_succeeded';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
    case Lockout = 'lockout';
    case PasswordReset = 'password_reset';
    case PasswordChanged = 'password_changed';
    case TwoFactorFailed = 'two_factor_failed';
    case TenantMismatch = 'tenant_mismatch';
    case ImpersonationStarted = 'impersonation_started';
    case ImpersonationEnded = 'impersonation_ended';

    public function label(): string
    {
        return __("core::enums.login_event_type.{$this->value}");
    }
}
