<?php

declare(strict_types=1);

namespace Modules\Notification\Services\Resolvers;

use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Services\RoleHolderLookup;

/**
 * Users holding any of resolver_config.roles (role slugs) whose assignment covers the event branch.
 * Without a branch, every active holder of the role in the organization is returned.
 */
final class UsersWithRoleInBranchResolver implements RecipientResolver
{
    public function __construct(
        private readonly RoleHolderLookup $roles,
    ) {}

    public function key(): string
    {
        return 'users_with_role_in_branch';
    }

    public function resolve(object $event, array $context): array
    {
        $config = is_array($context['resolver_config'] ?? null) ? $context['resolver_config'] : [];

        $branchId = $config['branch_id'] ?? $context['branch_id'] ?? null;
        $branchId = is_numeric($branchId) && (int) $branchId > 0 ? (int) $branchId : null;

        return $this->roles->recipients($this->roleSlugs($config), $branchId);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    private function roleSlugs(array $config): array
    {
        $roles = $config['roles'] ?? $config['role_slugs'] ?? $config['role_slug'] ?? [];
        $roles = is_string($roles) ? [$roles] : (is_array($roles) ? $roles : []);

        return array_values(array_filter($roles, static fn (mixed $slug): bool => is_string($slug) && $slug !== ''));
    }
}
