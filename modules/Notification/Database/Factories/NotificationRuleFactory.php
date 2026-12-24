<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notification\Models\NotificationRule;

/**
 * @extends Factory<NotificationRule>
 */
final class NotificationRuleFactory extends Factory
{
    protected $model = NotificationRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_key' => 'test.'.fake()->unique()->lexify('event_????'),
            'channels' => ['in_app'],
            'recipient_resolvers' => ['user'],
            'is_enabled' => true,
            'is_critical' => false,
            'quiet_hours_exempt' => false,
            'conditions' => null,
        ];
    }

    public function forEvent(string $eventKey): self
    {
        return $this->state(fn (): array => ['event_key' => $eventKey]);
    }

    public function disabled(): self
    {
        return $this->state(fn (): array => ['is_enabled' => false]);
    }

    /**
     * @param  list<string>  $channels
     */
    public function channels(array $channels): self
    {
        return $this->state(fn (): array => ['channels' => $channels]);
    }
}
