<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Identity\Models\User;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationPreference;

/**
 * @extends Factory<NotificationPreference>
 */
final class NotificationPreferenceFactory extends Factory
{
    protected $model = NotificationPreference::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'event_key' => 'test.event',
            'channel' => NotificationChannel::Sms->value,
            'is_enabled' => false,
        ];
    }

    public function forUser(int $userId): self
    {
        return $this->state(fn (): array => ['user_id' => $userId]);
    }

    public function optOut(string $eventKey, NotificationChannel $channel): self
    {
        return $this->state(fn (): array => [
            'event_key' => $eventKey,
            'channel' => $channel->value,
            'is_enabled' => false,
        ]);
    }
}
