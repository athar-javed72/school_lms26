<?php

declare(strict_types=1);

namespace Modules\Notification\Enums;

enum DispatchStatus: string
{
    case Queued = 'queued';
    case HeldQuietHours = 'held_quiet_hours';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case SkippedQuota = 'skipped_quota';
    case SkippedPreference = 'skipped_preference';
    case SkippedDuplicate = 'skipped_duplicate';

    public function label(): string
    {
        return __("notification::enums.dispatch_status.{$this->value}");
    }

    public function isSkipped(): bool
    {
        return in_array($this, [self::SkippedQuota, self::SkippedPreference, self::SkippedDuplicate], true);
    }

    public function isFinal(): bool
    {
        return ! in_array($this, [self::Queued, self::HeldQuietHours], true);
    }

    /**
     * Statuses that count as "already sent" for dedupe (FR-NTF-010).
     *
     * @return list<string>
     */
    public static function dedupeBlockingValues(): array
    {
        return [
            self::Queued->value,
            self::HeldQuietHours->value,
            self::Sent->value,
            self::Delivered->value,
        ];
    }

    /**
     * D09 9.5 pill tone used by the delivery log.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Queued => 'info',
            self::Sent, self::Delivered => 'success',
            self::Failed => 'danger',
            self::HeldQuietHours => 'warning',
            self::Cancelled, self::SkippedQuota, self::SkippedPreference, self::SkippedDuplicate => 'neutral',
        };
    }
}
