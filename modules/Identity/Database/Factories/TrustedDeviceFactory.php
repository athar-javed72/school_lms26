<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;

/**
 * @extends Factory<TrustedDevice>
 */
final class TrustedDeviceFactory extends Factory
{
    protected $model = TrustedDevice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'device_name' => fake()->words(2, true),
            'fingerprint_hash' => hash('sha256', Str::random(32)),
            'platform' => fake()->randomElement(['web', 'android', 'ios']),
            'registered_at' => CarbonImmutable::now(),
            'last_used_at' => CarbonImmutable::now(),
            'revoked_at' => null,
            'revoked_by' => null,
        ];
    }

    public function forUser(User $user): self
    {
        return $this->state(fn (): array => [
            'user_id' => $user->id,
        ])->afterMaking(function (TrustedDevice $device) use ($user): void {
            $device->forceFill(['organization_id' => $user->organization_id]);
        })->afterCreating(function (TrustedDevice $device) use ($user): void {
            if ($device->organization_id === null && $user->organization_id !== null) {
                $device->forceFill(['organization_id' => $user->organization_id])->saveQuietly();
            }
        });
    }

    public function revoked(?int $revokedBy = null): self
    {
        return $this->state(fn (): array => [
            'revoked_at' => CarbonImmutable::now(),
            'revoked_by' => $revokedBy,
        ]);
    }
}
