<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDispatch;

/**
 * @extends Factory<NotificationDispatch>
 */
final class NotificationDispatchFactory extends Factory
{
    protected $model = NotificationDispatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'event_key' => 'test.event',
            'channel' => NotificationChannel::Sms->value,
            'recipient_type' => 'user',
            'recipient_id' => fake()->numberBetween(1, 100000),
            'recipient_address' => '+92300'.fake()->numerify('#######'),
            'notification_template_id' => null,
            'locale' => 'en',
            'rendered_subject' => null,
            'rendered_body' => 'Test message',
            'segments' => 1,
            'dedupe_key' => hash('sha256', fake()->unique()->uuid()),
            'status' => DispatchStatus::Queued->value,
            'scheduled_for' => null,
            'sent_at' => null,
            'delivered_at' => null,
            'notification_provider_id' => null,
            'provider_message_id' => null,
            'cost_units' => null,
            'source_type' => null,
            'source_id' => null,
            'created_at' => CarbonImmutable::now(),
        ];
    }

    public function status(DispatchStatus $status): self
    {
        return $this->state(fn (): array => ['status' => $status->value]);
    }

    public function channel(NotificationChannel $channel): self
    {
        return $this->state(fn (): array => ['channel' => $channel->value]);
    }

    public function held(CarbonImmutable $until): self
    {
        return $this->state(fn (): array => [
            'status' => DispatchStatus::HeldQuietHours->value,
            'scheduled_for' => $until,
        ]);
    }

    public function sent(string $providerMessageId): self
    {
        return $this->state(fn (): array => [
            'status' => DispatchStatus::Sent->value,
            'sent_at' => CarbonImmutable::now(),
            'provider_message_id' => $providerMessageId,
        ]);
    }
}
