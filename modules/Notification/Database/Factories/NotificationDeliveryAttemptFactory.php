<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notification\Enums\DeliveryAttemptStatus;
use Modules\Notification\Models\NotificationDeliveryAttempt;

/**
 * @extends Factory<NotificationDeliveryAttempt>
 */
final class NotificationDeliveryAttemptFactory extends Factory
{
    protected $model = NotificationDeliveryAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'notification_dispatch_id' => fake()->numberBetween(1, 100000),
            'attempt_no' => 1,
            'notification_provider_id' => null,
            'request_summary' => ['driver' => 'log'],
            'response_code' => '200',
            'response_body' => null,
            'status' => DeliveryAttemptStatus::Succeeded->value,
            'error' => null,
            'created_at' => CarbonImmutable::now(),
        ];
    }

    public function failed(string $error = 'Provider error'): self
    {
        return $this->state(fn (): array => [
            'status' => DeliveryAttemptStatus::Failed->value,
            'response_code' => '500',
            'error' => $error,
        ]);
    }
}
