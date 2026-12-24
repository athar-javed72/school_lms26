<?php

declare(strict_types=1);

namespace Modules\Notification\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationProvider;

/**
 * @extends Factory<NotificationProvider>
 */
final class NotificationProviderFactory extends Factory
{
    protected $model = NotificationProvider::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel' => NotificationChannel::Sms->value,
            'driver' => 'http',
            'name' => 'Aggregator '.fake()->unique()->lexify('????'),
            'credentials' => [
                'method' => 'POST',
                'url' => 'https://sms.example.test/api/send',
                'format' => 'json',
                'auth' => ['type' => 'bearer', 'token' => 'test-token'],
                'fields' => ['to' => 'to', 'body' => 'message', 'sender' => 'from', 'unicode' => 'unicode'],
                'to_format' => 'digits',
                'success' => ['http_status' => [200], 'json_path' => 'status', 'equals' => ['OK']],
                'message_id_path' => 'message_id',
            ],
            'sender_id' => 'DARSORA',
            'is_primary' => true,
            'is_fallback' => false,
            'is_active' => true,
            'rate_limit_per_minute' => null,
        ];
    }

    public function driver(string $driver): self
    {
        return $this->state(fn (): array => ['driver' => $driver]);
    }

    public function fallback(): self
    {
        return $this->state(fn (): array => ['is_primary' => false, 'is_fallback' => true]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function rateLimited(int $perMinute): self
    {
        return $this->state(fn (): array => ['rate_limit_per_minute' => $perMinute]);
    }
}
