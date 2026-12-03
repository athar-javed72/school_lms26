<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;

final class NotifyNewDeviceLogin
{
    public function __construct(
        private readonly OtpDelivery $otpDelivery,
    ) {}

    public function execute(Request $request, User $user, string $deviceToken): void
    {
        $fingerprint = hash('sha256', $deviceToken.'|'.$this->userAgentFamily((string) $request->userAgent()));

        $known = TrustedDevice::query()
            ->withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('fingerprint_hash', $fingerprint)
            ->whereNull('revoked_at')
            ->exists();

        $request->session()->put('auth.device_fingerprint', $fingerprint);

        if ($known) {
            return;
        }

        if (! is_string($user->email) || $user->email === '') {
            return;
        }

        $this->otpDelivery->send(
            destination: $user->email,
            code: 'NEW-DEVICE',
            purpose: OtpPurpose::TrustedDevice,
            channel: OtpChannel::Email,
            user: $user,
        );
    }

    private function userAgentFamily(string $userAgent): string
    {
        $normalized = Str::lower($userAgent);

        if (str_contains($normalized, 'chrome') && ! str_contains($normalized, 'edg')) {
            return 'chrome';
        }

        if (str_contains($normalized, 'firefox')) {
            return 'firefox';
        }

        if (str_contains($normalized, 'safari') && ! str_contains($normalized, 'chrome')) {
            return 'safari';
        }

        if (str_contains($normalized, 'edg')) {
            return 'edge';
        }

        return 'other';
    }
}
