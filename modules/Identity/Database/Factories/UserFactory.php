<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Organization;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    private static ?string $cachedPassword = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = Str::lower(Str::random(8));

        return [
            'organization_id' => null,
            'name' => fake()->name(),
            'name_ur' => null,
            'email' => "user.{$suffix}@darsora.test",
            'mobile_e164' => '+92300'.fake()->numerify('#######'),
            'username' => "user_{$suffix}",
            'password' => self::$cachedPassword ??= Hash::make('Password123!'),
            'locale' => 'en',
            'status' => UserStatus::Active,
            'must_change_password' => false,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'email_verified_at' => now(),
            'mobile_verified_at' => now(),
            'failed_login_count' => 0,
            'locked_until' => null,
            'password_changed_at' => now(),
            'last_login_at' => null,
            'last_login_ip' => null,
            'preferred_branch_id' => null,
            'preferred_portal' => null,
            'deactivated_at' => null,
        ];
    }

    public function platformUser(): self
    {
        return $this->state(fn (): array => [
            'organization_id' => null,
            'preferred_branch_id' => null,
            'preferred_portal' => 'platform',
        ]);
    }

    public function inOrganization(Organization|int $organization): self
    {
        $organizationId = $organization instanceof Organization
            ? $organization->id
            : $organization;

        return $this->state(fn (): array => [
            'organization_id' => $organizationId,
            'preferred_portal' => 'app',
        ]);
    }

    public function locked(): self
    {
        return $this->state(fn (): array => [
            'status' => UserStatus::Locked,
            'failed_login_count' => 10,
            'locked_until' => now()->addMinutes(15),
        ]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => [
            'status' => UserStatus::Inactive,
            'deactivated_at' => now(),
        ]);
    }
}
