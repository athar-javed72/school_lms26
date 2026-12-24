<?php

declare(strict_types=1);

namespace Modules\Notification\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Services\NotificationDispatcher;
use Modules\Notification\Services\QuietHoursEvaluator;

/**
 * Releases dispatches held by quiet hours once the organization's quiet window has ended (AC-NTF-02).
 */
final class ReleaseQuietHoursForOrganization implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $organizationId,
    ) {
        $this->tenantOrganizationId = $organizationId;
        $this->tenantCaptured = true;
        $this->onQueue(SendDispatch::QUEUE);
    }

    public function handle(NotificationDispatcher $dispatcher, QuietHoursEvaluator $quietHours): void
    {
        $now = CarbonImmutable::now();

        if ($quietHours->isQuietNow($this->organizationId, $now)) {
            return;
        }

        NotificationDispatch::query()
            ->where('organization_id', $this->organizationId)
            ->where('status', DispatchStatus::HeldQuietHours->value)
            ->where('scheduled_for', '<=', $now)
            ->chunkById(200, function (Collection $dispatches) use ($dispatcher): void {
                foreach ($dispatches as $dispatch) {
                    /** @var NotificationDispatch $dispatch */
                    $released = NotificationDispatch::query()
                        ->whereKey($dispatch->id)
                        ->where('status', DispatchStatus::HeldQuietHours->value)
                        ->update(['status' => DispatchStatus::Queued->value]);

                    if ($released === 1) {
                        $dispatch->status = DispatchStatus::Queued;
                        $dispatcher->enqueue($dispatch);
                    }
                }
            });
    }
}
