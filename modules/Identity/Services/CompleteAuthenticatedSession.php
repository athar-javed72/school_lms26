<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Actions\NotifyNewDeviceLogin;
use Modules\Identity\Http\Middleware\IdleTimeout;
use Modules\Identity\Models\User;

final class CompleteAuthenticatedSession
{
    public function __construct(
        private readonly NotifyNewDeviceLogin $notifyNewDeviceLogin,
        private readonly DeviceTokenCookie $deviceTokenCookie,
    ) {}

    public function complete(Request $request, User $user, bool $remember = false): string
    {
        Auth::login($user, $remember);

        $request->session()->regenerate();

        $now = CarbonImmutable::now();
        $request->session()->put(IdleTimeout::SESSION_AUTHENTICATED_AT, $now->toIso8601String());
        $request->session()->put(IdleTimeout::SESSION_LAST_ACTIVITY_AT, $now->toIso8601String());

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put('auth.two_factor_confirmed', true);
        } else {
            $request->session()->forget('auth.two_factor_confirmed');
        }

        $deviceToken = $this->deviceTokenCookie->ensure($request);

        // Staff and platform users receive a new-device notice; trusted enrolment needs OTP (SCR-IAM-011).
        if ($user->preferred_portal !== 'guardian' && $user->preferred_portal !== 'student') {
            $this->notifyNewDeviceLogin->execute($request, $user, $deviceToken);
        }

        return $deviceToken;
    }
}
