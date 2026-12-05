<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Services\PhoneNumberNormalizer;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Contracts\TenantIdentitySetup as TenantIdentitySetupContract;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Organization;

final class TenantIdentitySetup implements TenantIdentitySetupContract
{
    public function __construct(
        private readonly SeedRoleTemplatesForOrganization $seedRoleTemplates,
        private readonly PhoneNumberNormalizer $phoneNormalizer,
        private readonly OtpService $otp,
    ) {}

    public function seedRoleTemplates(int $organizationId): int
    {
        $organization = Organization::query()->findOrFail($organizationId);

        return $this->seedRoleTemplates->execute($organization);
    }

    public function createOwner(
        int $organizationId,
        string $name,
        ?string $nameUr,
        ?string $email,
        ?string $mobile,
        string $locale,
    ): User {
        $organization = Organization::query()->findOrFail($organizationId);
        $snapshot = Tenancy::current()->snapshot();

        try {
            Tenancy::actAs($organization);

            $mobileE164 = null;
            if (is_string($mobile) && trim($mobile) !== '') {
                $mobileE164 = $this->phoneNormalizer->toE164($mobile);
            }

            $normalizedEmail = is_string($email) && trim($email) !== ''
                ? mb_strtolower(trim($email))
                : null;

            $user = User::withoutAuditing(static function () use ($name, $nameUr, $normalizedEmail, $mobileE164, $locale): User {
                return User::query()->create([
                    'name' => $name,
                    'name_ur' => $nameUr,
                    'email' => $normalizedEmail,
                    'mobile_e164' => $mobileE164,
                    'username' => null,
                    'password' => bin2hex(random_bytes(24)),
                    'locale' => $locale,
                    'status' => UserStatus::Active,
                    'must_change_password' => true,
                ]);
            });

            $role = Role::query()->where('slug', 'org_owner')->firstOrFail();

            UserRoleAssignment::query()->create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'scope_type' => ScopeType::Organization,
                'scope_id' => null,
                'visibility' => null,
                'starts_on' => CarbonImmutable::today()->toDateString(),
                'ends_on' => null,
                'assigned_by' => $user->id,
                'reason' => 'Provisioned organization owner',
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            return $user;
        } finally {
            Tenancy::current()->restore($snapshot);
        }
    }

    public function sendOwnerActivation(User $owner): void
    {
        $destination = $owner->email ?? $owner->mobile_e164;
        if (! is_string($destination) || $destination === '') {
            return;
        }

        $this->otp->issue($destination, OtpPurpose::Activation, $owner);
    }
}
