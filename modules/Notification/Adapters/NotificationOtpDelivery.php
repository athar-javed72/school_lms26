<?php

declare(strict_types=1);

namespace Modules\Notification\Adapters;

use Illuminate\Support\Str;
use Modules\Core\Contracts\TenantHostResolver;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Services\NotificationDispatcher;
use Throwable;

/**
 * Identity OtpDelivery routed through the notification engine (P02.2 task 9). OtpService is unchanged.
 * Templates receive only the code (and the activation link for invitations), never passwords or CNIC.
 * Users without an organization (platform staff) keep the previous Identity delivery.
 */
final class NotificationOtpDelivery implements OtpDelivery
{
    /** Sentinel codes used by Identity for notices that carry no OTP. */
    private const LOCKOUT_SENTINEL = 'LOCKOUT';

    private const NEW_DEVICE_SENTINEL = 'NEW-DEVICE';

    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly TenantHostResolver $hosts,
        private readonly ?OtpDelivery $fallback = null,
    ) {}

    public function send(
        string $destination,
        string $code,
        OtpPurpose $purpose,
        OtpChannel $channel,
        ?User $user = null,
    ): void {
        $organizationId = ($user !== null ? $user->organization_id : null) ?? Tenancy::current()->organizationId;
        if ($organizationId === null) {
            $this->fallback?->send($destination, $code, $purpose, $channel, $user);

            return;
        }

        [$eventKey, $payload] = $this->map($code, $purpose, (int) $organizationId);

        $recipient = new ResolvedRecipient(
            userId: $user !== null ? (int) $user->id : null,
            recipientType: $user !== null ? 'user' : 'address',
            recipientId: $user !== null ? (int) $user->id : 0,
            address: $destination,
            locale: is_string($user?->locale) && $user->locale !== '' ? $user->locale : null,
            email: $channel === OtpChannel::Email ? $destination : null,
            mobile: $channel === OtpChannel::Sms ? $destination : null,
        );

        try {
            $this->dispatcher->dispatchEventKey($eventKey, $payload, $user, [
                'organization_id' => (int) $organizationId,
                'user_id' => $user?->id,
                'recipients' => [$recipient],
                'channels' => [$channel === OtpChannel::Email ? 'email' : 'sms'],
                'dedupe_salt' => (string) Str::ulid(),
            ]);
        } catch (Throwable $exception) {
            if ($this->fallback === null) {
                throw $exception;
            }

            report($exception);
            $this->fallback->send($destination, $code, $purpose, $channel, $user);
        }
    }

    /**
     * @return array{0: string, 1: array<string, string|int>}
     */
    private function map(string $code, OtpPurpose $purpose, int $organizationId): array
    {
        if ($purpose === OtpPurpose::PasswordChanged) {
            return ['identity.password_changed', []];
        }

        if ($code === self::LOCKOUT_SENTINEL) {
            return ['identity.account_locked', ['minutes' => 15]];
        }

        if ($code === self::NEW_DEVICE_SENTINEL) {
            return ['identity.new_device', []];
        }

        return match ($purpose) {
            OtpPurpose::Activation => ['platform.owner_invitation', [
                'code' => $code,
                'minutes' => 5,
                'link' => $this->activationLink($organizationId),
            ]],
            OtpPurpose::PasswordReset => ['identity.password_reset', ['code' => $code, 'minutes' => 5]],
            default => ['identity.otp_code', ['code' => $code, 'minutes' => 5]],
        };
    }

    private function activationLink(int $organizationId): string
    {
        $host = $this->hosts->primaryHost($organizationId);
        if ($host === null || $host === '') {
            return '';
        }

        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $scheme = is_string($scheme) && $scheme !== '' ? $scheme : 'https';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $portSuffix = is_int($port) && ! in_array($port, [80, 443], true) ? ':'.$port : '';

        return $scheme.'://'.$host.$portSuffix.'/otp';
    }
}
