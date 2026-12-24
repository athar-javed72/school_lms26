<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Notification\Adapters\FakeSmsGateway;
use Modules\Notification\Adapters\HttpSmsGateway;
use Modules\Notification\Adapters\LogSmsGateway;
use Modules\Notification\Contracts\SmsGateway;
use Modules\Notification\Data\SmsGatewayCandidate;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationProvider;
use Modules\Settings\Models\PlatformSetting;

/**
 * Builds SMS gateways from notification_providers rows. Credentials stay inside the gateway
 * instance and are never returned, logged or stored in attempts.
 */
final class SmsGatewayFactory
{
    public const PLATFORM_SETTING_KEY = 'notification.platform_sms_provider';

    /**
     * Send order: organization providers (primary, then others, fallbacks last); when there are none,
     * the platform fallback for identity-critical messages (DEC-243); in local and testing the
     * container-bound SmsGateway closes the list so development never needs a real aggregator.
     *
     * @return list<SmsGatewayCandidate>
     */
    public function candidates(bool $identityCritical): array
    {
        $candidates = [];

        $providers = NotificationProvider::query()
            ->activeForChannel(NotificationChannel::Sms)
            ->get();

        foreach ($providers as $provider) {
            $candidates[] = new SmsGatewayCandidate(
                gateway: $this->forProvider($provider),
                providerId: (int) $provider->id,
                label: $provider->name,
                rateLimitPerMinute: $provider->rate_limit_per_minute,
            );
        }

        if ($candidates !== []) {
            return $candidates;
        }

        if ($identityCritical) {
            $platform = $this->platformFallback();
            if ($platform !== null) {
                return [$platform];
            }
        }

        if (app()->environment(['local', 'testing'])) {
            return [new SmsGatewayCandidate(
                gateway: app(SmsGateway::class),
                providerId: null,
                label: 'default',
            )];
        }

        return [];
    }

    public function forProvider(NotificationProvider $provider): SmsGateway
    {
        return $this->build($provider->driver, $provider->credentials, $provider->sender_id, $provider->name);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function build(string $driver, array $credentials, ?string $senderId, string $label): SmsGateway
    {
        return match ($driver) {
            'http' => new HttpSmsGateway($credentials, $senderId, $label, app(OutboundUrlGuard::class)),
            'log' => app(LogSmsGateway::class),
            'fake' => app(FakeSmsGateway::class),
            default => throw new InvalidArgumentException("Unknown SMS driver [{$driver}]."),
        };
    }

    /**
     * Platform super admin provider stored encrypted in platform settings (DEC-243).
     * Accepts either an encrypted JSON string or an array whose credentials entry is encrypted.
     */
    public function platformFallback(): ?SmsGatewayCandidate
    {
        $stored = PlatformSetting::query()->where('setting_key', self::PLATFORM_SETTING_KEY)->value('value');
        $config = $this->decode($stored);
        if ($config === null || ($config['is_active'] ?? true) === false) {
            return null;
        }

        $credentials = $this->decode($config['credentials'] ?? null) ?? [];
        $driver = is_string($config['driver'] ?? null) ? $config['driver'] : 'http';

        try {
            $gateway = $this->build(
                $driver,
                $credentials,
                is_string($config['sender_id'] ?? null) ? $config['sender_id'] : null,
                'platform',
            );
        } catch (InvalidArgumentException) {
            return null;
        }

        $rate = $config['rate_limit_per_minute'] ?? null;

        return new SmsGatewayCandidate(
            gateway: $gateway,
            providerId: null,
            label: 'platform',
            rateLimitPerMinute: is_numeric($rate) ? (int) $rate : null,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(mixed $value): ?array
    {
        if (is_array($value)) {
            /** @var array<string, mixed> $value */
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $value = Crypt::decryptString($value);
        } catch (DecryptException) {
            // Already plain JSON.
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
