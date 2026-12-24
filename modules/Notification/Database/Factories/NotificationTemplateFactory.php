<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationTemplate;

/**
 * @extends Factory<NotificationTemplate>
 */
final class NotificationTemplateFactory extends Factory
{
    protected $model = NotificationTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_key' => 'test.'.fake()->unique()->lexify('event_????'),
            'channel' => NotificationChannel::Sms->value,
            'locale' => 'en',
            'institution_id' => null,
            'subject' => null,
            'body' => 'Hello {{name}}',
            'provider_template_ref' => null,
            'is_active' => true,
        ];
    }

    public function forEvent(string $eventKey, NotificationChannel $channel = NotificationChannel::Sms, string $locale = 'en'): self
    {
        return $this->state(fn (): array => [
            'event_key' => $eventKey,
            'channel' => $channel->value,
            'locale' => $locale,
        ]);
    }

    public function urdu(): self
    {
        return $this->state(fn (): array => ['locale' => 'ur']);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
