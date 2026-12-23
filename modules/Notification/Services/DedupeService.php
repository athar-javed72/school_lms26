<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\SettingReader;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDispatch;

/**
 * Same event, recipient, channel and source record within notification.dedupe_minutes is sent once (FR-NTF-010).
 */
final class DedupeService
{
    public const DEFAULT_MINUTES = 10;

    public function __construct(
        private readonly SettingReader $settings,
    ) {}

    /**
     * $salt distinguishes messages that must never collapse (each OTP issue carries its own).
     */
    public function hash(
        string $eventKey,
        ResolvedRecipient $recipient,
        NotificationChannel $channel,
        ?string $sourceType,
        ?int $sourceId,
        ?string $salt = null,
    ): string {
        $parts = [
            $eventKey,
            $recipient->recipientType,
            (string) $recipient->recipientId,
            $recipient->recipientId === 0 ? mb_strtolower($recipient->address) : '',
            $channel->value,
            $sourceType ?? '',
            $sourceId !== null ? (string) $sourceId : '',
            $salt ?? '',
        ];

        return hash('sha256', implode('|', $parts));
    }

    public function isDuplicate(string $dedupeKey, ?CarbonImmutable $now = null): bool
    {
        $minutes = $this->windowMinutes();
        if ($minutes === 0) {
            return false;
        }

        return NotificationDispatch::query()
            ->where('dedupe_key', $dedupeKey)
            ->where('created_at', '>=', ($now ?? CarbonImmutable::now())->subMinutes($minutes))
            ->whereIn('status', DispatchStatus::dedupeBlockingValues())
            ->exists();
    }

    public function windowMinutes(): int
    {
        $value = $this->settings->get('notification.dedupe_minutes', self::DEFAULT_MINUTES);

        return is_numeric($value) ? max(0, (int) $value) : self::DEFAULT_MINUTES;
    }
}
