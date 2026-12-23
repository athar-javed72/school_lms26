<?php

declare(strict_types=1);

namespace Modules\Notification\Jobs;

use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Services\ChannelSender;
use Modules\Notification\Services\TenantRunner;
use Throwable;

/**
 * Sends one notification_dispatches row. Encrypted because the payload may carry an OTP body
 * that the stored snapshot masks. Provider retries are driven by ChannelSender through release().
 */
final class SendDispatch implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;

    public const QUEUE = 'notifications';

    public const CRITICAL_QUEUE = 'critical';

    /** Unexpected exceptions (not provider failures) before the job is failed. */
    public int $maxExceptions = 3;

    public int $timeout = 60;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly int $dispatchId,
        public readonly ?string $subject = null,
        public readonly ?string $body = null,
        public readonly ?string $url = null,
    ) {
        $this->onQueue(self::QUEUE);
    }

    /**
     * Long enough for three retries on two providers plus rate-limit waits.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(3);
    }

    public function handle(ChannelSender $sender): void
    {
        /** @var NotificationDispatch|null $dispatch */
        $dispatch = NotificationDispatch::query()->find($this->dispatchId);
        if ($dispatch === null) {
            return;
        }

        $outcome = $sender->send($dispatch, $this->subject, $this->body, $this->url);

        if ($outcome->retry) {
            $this->release($outcome->delaySeconds);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $organizationId = $this->tenantOrganizationId;
        if ($organizationId === null) {
            return;
        }

        app(TenantRunner::class)->run($organizationId, function (): void {
            NotificationDispatch::query()
                ->whereKey($this->dispatchId)
                ->where('status', DispatchStatus::Queued->value)
                ->update(['status' => DispatchStatus::Failed->value]);
        });
    }
}
