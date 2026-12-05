<?php

declare(strict_types=1);

namespace Modules\Identity\Adapters;

use Illuminate\Support\Facades\Log;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Services\ActivationLink;

final class LogOtpDelivery implements OtpDelivery
{
    public function __construct(
        private readonly EmailOtpDelivery $emailDelivery,
        private readonly ActivationLink $activationLink,
    ) {}

    public function send(
        string $destination,
        string $code,
        OtpPurpose $purpose,
        OtpChannel $channel,
        ?User $user = null,
    ): void {
        if (app()->environment('production')) {
            throw new DomainRuleViolation(
                errorCode: 'identity.otp_log_delivery_forbidden',
                translationKey: 'identity::errors.otp_log_delivery_forbidden',
            );
        }

        if ($channel === OtpChannel::Email) {
            $this->emailDelivery->send($destination, $code, $purpose, $channel, $user);
        }

        if ($purpose === OtpPurpose::PasswordChanged) {
            Log::channel('security')->info('[DEV-ONLY] Password changed notice', [
                'destination' => $destination,
                'purpose' => $purpose->value,
                'channel' => $channel->value,
                'user_id' => $user?->id,
            ]);

            return;
        }

        $activationUrl = $purpose === OtpPurpose::Activation ? $this->activationLink->forUser($user) : null;

        Log::channel('security')->info('[DEV-ONLY] OTP issued', [
            'destination' => $destination,
            'purpose' => $purpose->value,
            'channel' => $channel->value,
            'otp' => $code,
            'user_id' => $user?->id,
            'activation_url' => $activationUrl,
        ]);

        if (app()->environment('local')) {
            file_put_contents(
                storage_path('logs/dev-otp.log'),
                json_encode([
                    'at' => now()->toIso8601String(),
                    'destination' => $destination,
                    'purpose' => $purpose->value,
                    'otp' => $code,
                    'activation_url' => $activationUrl,
                ], JSON_UNESCAPED_SLASHES).PHP_EOL,
                FILE_APPEND,
            );
        }
    }
}
