<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\SettingReader;
use Modules\Notification\Enums\NotificationChannel;

/**
 * Quiet hours (default 21:00 to 07:00 organization time) hold non-urgent SMS and WhatsApp (AC-NTF-02).
 */
final class QuietHoursEvaluator
{
    public const DEFAULT_START = '21:00';

    public const DEFAULT_END = '07:00';

    public function __construct(
        private readonly SettingReader $settings,
        private readonly TenantRunner $tenants,
    ) {}

    /**
     * When the message must wait, the moment quiet hours end (app timezone); null to send now.
     */
    public function holdUntil(
        int $organizationId,
        NotificationChannel $channel,
        bool $bypass,
        ?CarbonImmutable $now = null,
    ): ?CarbonImmutable {
        if ($bypass || ! $channel->respectsQuietHours()) {
            return null;
        }

        $window = $this->window();
        if ($window === null) {
            return null;
        }

        [$start, $end] = $window;
        $appTimezone = (string) config('app.timezone', 'UTC');
        $local = ($now ?? CarbonImmutable::now())->setTimezone($this->tenants->timezone($organizationId));

        $startToday = $local->setTimeFromTimeString($start)->startOfMinute();
        $endToday = $local->setTimeFromTimeString($end)->startOfMinute();

        if ($startToday->lessThan($endToday)) {
            if ($local->greaterThanOrEqualTo($startToday) && $local->lessThan($endToday)) {
                return $endToday->setTimezone($appTimezone);
            }

            return null;
        }

        if ($local->greaterThanOrEqualTo($startToday)) {
            return $endToday->addDay()->setTimezone($appTimezone);
        }

        if ($local->lessThan($endToday)) {
            return $endToday->setTimezone($appTimezone);
        }

        return null;
    }

    public function isQuietNow(int $organizationId, ?CarbonImmutable $now = null): bool
    {
        return $this->holdUntil($organizationId, NotificationChannel::Sms, false, $now) !== null;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function window(): ?array
    {
        $start = $this->time('notification.quiet_hours_start', self::DEFAULT_START);
        $end = $this->time('notification.quiet_hours_end', self::DEFAULT_END);

        return $start === $end ? null : [$start, $end];
    }

    private function time(string $key, string $default): string
    {
        $value = $this->settings->get($key, $default);
        if (! is_string($value) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            return $default;
        }

        return $value;
    }
}
