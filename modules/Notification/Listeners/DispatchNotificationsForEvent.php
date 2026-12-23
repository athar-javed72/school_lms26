<?php

declare(strict_types=1);

namespace Modules\Notification\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Modules\Notification\Services\NotificationDispatcher;
use Throwable;

/**
 * Registered for every domain event class in the NotificationEventRegistry. Runs only after the
 * business transaction commits (BR-NTF-01); a notification failure never breaks the business flow.
 */
final class DispatchNotificationsForEvent implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    public function handle(object $event): void
    {
        try {
            $this->dispatcher->dispatch($event);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
