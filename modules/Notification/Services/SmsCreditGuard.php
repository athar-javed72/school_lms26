<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Contracts\PlanLimitChecker;
use Modules\Core\Contracts\SettingReader;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Events\SmsCreditThresholdReached;
use Modules\Notification\Models\NotificationDispatch;

/**
 * Plan SMS credit cap (FR-NTF-012): warn owners at the warning percent and at 100%, block at 100% except urgent.
 */
final class SmsCreditGuard
{
    public const LIMIT_COLUMN = 'sms_credits_monthly';

    public const DEFAULT_WARNING_PERCENT = 80;

    public function __construct(
        private readonly PlanLimitChecker $limits,
        private readonly SettingReader $settings,
        private readonly TenantRunner $tenants,
    ) {}

    public function limit(int $organizationId): ?int
    {
        return $this->limits->limit($organizationId, self::LIMIT_COLUMN);
    }

    /**
     * Segments committed this calendar month (organization time). Queued and held messages count
     * so a burst cannot overshoot the cap before workers send it.
     */
    public function usedThisMonth(int $organizationId, ?CarbonImmutable $now = null): int
    {
        $monthStart = ($now ?? CarbonImmutable::now())
            ->setTimezone($this->tenants->timezone($organizationId))
            ->startOfMonth()
            ->setTimezone((string) config('app.timezone', 'UTC'));

        $sum = NotificationDispatch::query()
            ->where('organization_id', $organizationId)
            ->where('channel', NotificationChannel::Sms->value)
            ->whereIn('status', [
                DispatchStatus::Queued->value,
                DispatchStatus::HeldQuietHours->value,
                DispatchStatus::Sent->value,
                DispatchStatus::Delivered->value,
            ])
            ->where('created_at', '>=', $monthStart)
            ->sum('segments');

        return (int) $sum;
    }

    public function remaining(int $organizationId): ?int
    {
        $limit = $this->limit($organizationId);

        return $limit === null ? null : max(0, $limit - $this->usedThisMonth($organizationId));
    }

    /**
     * True when the message may be sent. Fires threshold warnings once per threshold per month.
     */
    public function allows(int $organizationId, int $segments, bool $urgent, ?CarbonImmutable $now = null): bool
    {
        $limit = $this->limit($organizationId);
        if ($limit === null) {
            return true;
        }

        $used = $this->usedThisMonth($organizationId, $now);

        if ($limit <= 0 || $used >= $limit) {
            $this->warnOnce($organizationId, 100, $used, $limit, $now);

            return $urgent;
        }

        $projected = $used + max(0, $segments);
        foreach ($this->thresholds() as $threshold) {
            if ($projected * 100 >= $threshold * $limit) {
                $this->warnOnce($organizationId, $threshold, $projected, $limit, $now);
            }
        }

        return true;
    }

    /**
     * @return list<int>
     */
    private function thresholds(): array
    {
        $warning = $this->settings->get('notification.sms_credit_warning_percent', self::DEFAULT_WARNING_PERCENT);
        $warning = is_numeric($warning) ? (int) $warning : self::DEFAULT_WARNING_PERCENT;
        $warning = max(1, min(99, $warning));

        return [$warning, 100];
    }

    private function warnOnce(int $organizationId, int $threshold, int $used, int $limit, ?CarbonImmutable $now): void
    {
        $localNow = ($now ?? CarbonImmutable::now())->setTimezone($this->tenants->timezone($organizationId));
        $key = "org:{$organizationId}:notification:sms_credit_warning:{$localNow->format('Y-m')}:{$threshold}:v1";

        if (! Cache::add($key, true, $localNow->endOfMonth()->addDay())) {
            return;
        }

        event(new SmsCreditThresholdReached(
            organizationId: $organizationId,
            percent: $threshold,
            used: $used,
            limit: $limit,
        ));
    }
}
