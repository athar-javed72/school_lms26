<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Identity\Models\User;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Services\ProviderCredentials;

/**
 * SCR-NTF-006: creates or updates an organization SMS provider. Credentials are write-only:
 * blank values on update keep the stored secret and nothing is ever echoed back or written
 * to the audit trail beyond the names of the keys that changed.
 */
final class SaveNotificationProvider
{
    public function __construct(
        private readonly ProviderCredentials $credentials,
        private readonly AuditRecorder $auditRecorder,
        private readonly OutboundUrlGuard $urlGuard,
    ) {}

    /**
     * @return list<string>
     */
    public static function drivers(): array
    {
        return app()->isProduction() ? ['http'] : ['http', 'log'];
    }

    /**
     * @param  array{name: string, driver: string, sender_id?: string|null, is_primary?: bool, is_fallback?: bool, is_active?: bool, rate_limit_per_minute?: int|null}  $attributes
     * @param  array<string, mixed>|null  $credentials  null keeps the stored credentials
     */
    public function execute(
        User $actor,
        ?NotificationProvider $provider,
        array $attributes,
        ?array $credentials,
        ?string $webhookToken,
    ): NotificationProvider {
        $driver = $attributes['driver'];
        if (! in_array($driver, self::drivers(), true)) {
            throw new DomainRuleViolation(
                errorCode: 'notification.provider_driver_invalid',
                translationKey: 'notification::errors.provider_driver_invalid',
            );
        }

        $existing = $provider->credentials ?? [];
        $merged = $credentials === null ? $existing : $this->credentials->mergeKeepingBlanks($credentials, $existing);

        $webhookToken = trim((string) $webhookToken);
        if ($webhookToken !== '') {
            $merged['webhook_token'] = $webhookToken;
        }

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

        $credentialsChanged = $merged !== $existing;
        $changedKeys = $this->changedKeys($existing, $merged);

        return DB::transaction(function () use ($actor, $provider, $attributes, $driver, $merged, $credentialsChanged, $changedKeys): NotificationProvider {
            $isPrimary = (bool) ($attributes['is_primary'] ?? false);

            if ($isPrimary) {
                NotificationProvider::query()
                    ->where('channel', NotificationChannel::Sms->value)
                    ->where('is_primary', true)
                    ->when($provider !== null, static fn ($query) => $query->whereKeyNot($provider?->id))
                    ->lockForUpdate()
                    ->get()
                    ->each(static function (NotificationProvider $other) use ($actor): void {
                        $other->fill(['is_primary' => false, 'updated_by' => $actor->id])->save();
                    });
            }

            $values = [
                'name' => trim($attributes['name']),
                'driver' => $driver,
                'sender_id' => isset($attributes['sender_id']) && trim((string) $attributes['sender_id']) !== ''
                    ? trim((string) $attributes['sender_id'])
                    : null,
                'is_primary' => $isPrimary,
                'is_fallback' => (bool) ($attributes['is_fallback'] ?? false),
                'is_active' => (bool) ($attributes['is_active'] ?? true),
                'rate_limit_per_minute' => $attributes['rate_limit_per_minute'] ?? null,
                'credentials' => $merged,
                'updated_by' => $actor->id,
            ];

            if ($provider === null) {
                /** @var NotificationProvider $provider */
                $provider = NotificationProvider::query()->create([
                    ...$values,
                    'channel' => NotificationChannel::Sms->value,
                    'created_by' => $actor->id,
                ]);
            } else {
                $provider->fill($values)->save();
            }

            if ($credentialsChanged) {
                $this->auditRecorder->record(new AuditEntry(
                    action: 'notification.provider.credentials_changed',
                    module: 'notification',
                    auditableType: 'notification_provider',
                    auditableId: (int) $provider->id,
                    auditableUuid: $provider->uuid,
                    newValues: ['credential_keys' => $changedKeys],
                ));
            }

            return $provider;
        });
    }

    public function delete(NotificationProvider $provider): void
    {
        DB::transaction(static function () use ($provider): void {
            $provider->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    private function changedKeys(array $before, array $after): array
    {
        $keys = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $keys[] = (string) $key;
            }
        }
        sort($keys);

        return $keys;
    }
}
