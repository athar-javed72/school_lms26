<?php

declare(strict_types=1);

namespace Modules\Notification\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app channel of the engine: one row in the tenant-tagged notifications table.
 */
final class TemplatedNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url,
        public readonly string $eventKey,
        public readonly int $dispatchId,
        public readonly int $organizationId,
    ) {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [TenantDatabaseChannel::class];
    }

    /**
     * @return array{title: string, body: string, url: string|null, event_key: string, dispatch_id: int}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'event_key' => $this->eventKey,
            'dispatch_id' => $this->dispatchId,
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->eventKey;
    }
}
