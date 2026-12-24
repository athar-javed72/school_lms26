<?php

declare(strict_types=1);

namespace Modules\Notification\Notifications;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;
use Modules\Core\Tenancy\Tenancy;

/**
 * Database channel that tags each row with organization_id (D07 7.12) and does not require the
 * notifiable to use the Notifiable trait.
 */
final class TenantDatabaseChannel extends DatabaseChannel
{
    /**
     * @param  mixed  $notifiable
     */
    public function send($notifiable, Notification $notification): DatabaseNotification
    {
        if (! $notifiable instanceof Model) {
            throw new InvalidArgumentException('In-app notifications require an Eloquent notifiable.');
        }

        $notifiableId = $notifiable->getKey();

        return DatabaseNotification::query()->create([
            ...$this->buildPayload($notifiable, $notification),
            'notifiable_type' => $notifiable->getMorphClass(),
            'notifiable_id' => is_numeric($notifiableId) ? (int) $notifiableId : $notifiableId,
        ]);
    }

    /**
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        $organizationId = $notification instanceof TemplatedNotification
            ? $notification->organizationId
            : Tenancy::current()->requireOrganization();

        return [
            ...parent::buildPayload($notifiable, $notification),
            'organization_id' => $organizationId,
        ];
    }
}
