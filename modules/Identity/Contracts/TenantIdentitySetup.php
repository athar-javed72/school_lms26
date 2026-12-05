<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Modules\Identity\Models\User;

interface TenantIdentitySetup
{
    public function seedRoleTemplates(int $organizationId): int;

    public function createOwner(
        int $organizationId,
        string $name,
        ?string $nameUr,
        ?string $email,
        ?string $mobile,
        string $locale,
    ): User;

    public function sendOwnerActivation(User $owner): void;
}
