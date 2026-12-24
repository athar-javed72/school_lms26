<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Identity\Models\User;
use Modules\Notification\Services\ProviderCredentials;
use Modules\Notification\Services\SmsGatewayFactory;
use Modules\Settings\Models\PlatformSetting;

/**
 * SCR-PLT-016: the platform SMS fallback provider (DEC-243), stored as a platform setting whose
 * credentials entry is encrypted. Credentials are write-only; blank values keep the stored secret.
 */
final class UpdatePlatformSmsProvider
{
    public function __construct(
        private readonly ProviderCredentials $credentials,
        private readonly AuditRecorder $auditRecorder,
        private readonly OutboundUrlGuard $urlGuard,
    ) {}

    /**
     * @param  array<string, mixed>|null  $credentials  null keeps the stored credentials
     */
    public function execute(
        User $actor,
        string $driver,
        ?string $senderId,
        bool $isActive,
        ?int $rateLimitPerMinute,
        ?array $credentials,
    ): void {
        if (! in_array($driver, SaveNotificationProvider::drivers(), true)) {
            throw new DomainRuleViolation(
                errorCode: 'notification.provider_driver_invalid',
                translationKey: 'notification::errors.provider_driver_invalid',
            );
        }

        DB::transaction(function () use ($actor, $driver, $senderId, $isActive, $rateLimitPerMinute, $credentials): void {
            /** @var PlatformSetting|null $setting */
            $setting = PlatformSetting::query()
                ->where('setting_key', SmsGatewayFactory::PLATFORM_SETTING_KEY)
                ->lockForUpdate()
                ->first();

            $current = $this->decode($setting?->value);
            $existing = $this->decode($current['credentials'] ?? null);
            $merged = $credentials === null ? $existing : $this->credentials->mergeKeepingBlanks($credentials, $existing);

            if ($driver === 'http') {
                $url = $merged['url'] ?? null;
                if (! is_string($url) || trim($url) === '') {
                    throw new DomainRuleViolation(
                        errorCode: 'notification.provider_url_required',
                        translationKey: 'notification::errors.provider_url_required',
                    );
                }

                $this->urlGuard->validate($url);
            }

            $senderId = $senderId !== null && trim($senderId) !== '' ? trim($senderId) : null;
            $value = [
                'driver' => $driver,
                'sender_id' => $senderId,
                'is_active' => $isActive,
                'rate_limit_per_minute' => $rateLimitPerMinute,
                'credentials' => Crypt::encryptString((string) json_encode($merged, JSON_THROW_ON_ERROR)),
                'updated_at' => now()->toIso8601String(),
                'updated_by' => (int) $actor->id,
            ];

            if ($setting === null) {
                $setting = PlatformSetting::query()->create([
                    'setting_key' => SmsGatewayFactory::PLATFORM_SETTING_KEY,
                    'value' => $value,
                ]);
            } else {
                $setting->value = $value;
                $setting->save();
            }

            $this->auditRecorder->record(new AuditEntry(
                action: 'notification.platform_sms_provider.updated',
                module: 'notification',
                auditableType: 'platform_setting',
                auditableId: (int) $setting->id,
                oldValues: [
                    'driver' => $current['driver'] ?? null,
                    'sender_id' => $current['sender_id'] ?? null,
                    'is_active' => $current['is_active'] ?? null,
                    'rate_limit_per_minute' => $current['rate_limit_per_minute'] ?? null,
                ],
                newValues: [
                    'driver' => $driver,
                    'sender_id' => $senderId,
                    'is_active' => $isActive,
                    'rate_limit_per_minute' => $rateLimitPerMinute,
                    'credentials_changed' => $merged !== $existing,
                ],
            ));
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $value): array
    {
        if (is_array($value)) {
            /** @var array<string, mixed> $value */
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        try {
            $value = Crypt::decryptString($value);
        } catch (DecryptException) {
            // Plain JSON.
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
