<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Services\OtpService;

final class RegisterTrustedDevice
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {}

    /**
     * Register a trusted device after OTP confirmation (SCR-IAM-011 / PH-05 check-in).
     */
    public function execute(Request $request, User $user, string $deviceToken, string $otpCode): TrustedDevice
    {
        $destination = $user->mobile_e164 ?? $user->email;
        if (! is_string($destination) || $destination === '') {
            throw new DomainRuleViolation(
                errorCode: 'identity.trusted_device_destination_missing',
                translationKey: 'identity::errors.trusted_device_destination_missing',
            );
        }

        if (! $this->otpService->verify($destination, OtpPurpose::TrustedDevice, $otpCode)) {
            throw new DomainRuleViolation(
                errorCode: 'identity.otp_invalid',
                translationKey: 'identity::errors.otp_invalid',
            );
        }

        $fingerprint = $this->fingerprintHash($deviceToken, (string) $request->userAgent());
        $now = CarbonImmutable::now();

        $existing = TrustedDevice::query()
            ->withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('fingerprint_hash', $fingerprint)
            ->whereNull('revoked_at')
            ->first();

        if ($existing !== null) {
            $existing->forceFill(['last_used_at' => $now])->save();

            return $existing;
        }

        $device = new TrustedDevice([
            'user_id' => $user->id,
            'device_name' => $this->deviceName($request),
            'fingerprint_hash' => $fingerprint,
            'platform' => $this->platformFromUserAgent((string) $request->userAgent()),
            'registered_at' => $now,
            'last_used_at' => $now,
        ]);
        $device->forceFill(['organization_id' => $user->organization_id]);
        $device->save();

        return $device;
    }

    private function fingerprintHash(string $deviceToken, string $userAgent): string
    {
        $family = $this->userAgentFamily($userAgent);

        return hash('sha256', $deviceToken.'|'.$family);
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

    private function deviceName(Request $request): string
    {
        $family = $this->userAgentFamily((string) $request->userAgent());

        return match ($family) {
            'chrome' => 'Chrome',
            'firefox' => 'Firefox',
            'safari' => 'Safari',
            'edge' => 'Edge',
            default => 'Unknown browser',
        };
    }

    private function platformFromUserAgent(string $userAgent): ?string
    {
        $normalized = Str::lower($userAgent);

        if (str_contains($normalized, 'windows')) {
            return 'windows';
        }

        if (str_contains($normalized, 'android')) {
            return 'android';
        }

        if (str_contains($normalized, 'iphone') || str_contains($normalized, 'ipad')) {
            return 'ios';
        }

        if (str_contains($normalized, 'mac')) {
            return 'macos';
        }

        if (str_contains($normalized, 'linux')) {
            return 'linux';
        }

        return null;
    }
}
