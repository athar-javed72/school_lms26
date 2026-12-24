<?php

declare(strict_types=1);

namespace Modules\Notification\Services\Resolvers;

use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Services\RoleHolderLookup;

/**
 * Active holders of the org_owner role (any scope).
 */
final class OrganizationOwnersResolver implements RecipientResolver
{
    public const OWNER_ROLE = 'org_owner';

    public function __construct(
        private readonly RoleHolderLookup $roles,
    ) {}

    public function key(): string
    {
        return 'organization_owners';
    }

    public function resolve(object $event, array $context): array
    {
        return $this->roles->recipients([self::OWNER_ROLE], null);
    }
}
