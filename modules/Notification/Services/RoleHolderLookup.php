<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Carbon\CarbonImmutable;
use Modules\Core\Enums\ScopeType;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Organization\Models\Branch;

/**
 * Active holders of role slugs in the current organization, optionally limited to assignments
 * that cover a branch (organization, institution or branch scope).
 */
final class RoleHolderLookup
{
    /**
     * @param  list<string>  $roleSlugs
     * @return list<ResolvedRecipient>
     */
    public function recipients(array $roleSlugs, ?int $branchId): array
    {
        if ($roleSlugs === []) {
            return [];
        }

        $roleIds = Role::query()->whereIn('slug', $roleSlugs)->pluck('id')->all();
        if ($roleIds === []) {
            return [];
        }

        $institutionId = null;
        if ($branchId !== null) {
            $value = Branch::query()->whereKey($branchId)->value('institution_id');
            $institutionId = is_numeric($value) ? (int) $value : null;
        }

        $today = CarbonImmutable::now()->startOfDay();
        $userIds = [];

        $assignments = UserRoleAssignment::query()->whereIn('role_id', $roleIds)->get();
        foreach ($assignments as $assignment) {
            if (! $assignment->isActiveOn($today)) {
                continue;
            }

            $covers = match ($assignment->scope_type) {
                ScopeType::Organization => true,
                ScopeType::Branch => $branchId === null || (int) $assignment->scope_id === $branchId,
                ScopeType::Institution => $branchId === null
                    || ($institutionId !== null && (int) $assignment->scope_id === $institutionId),
            };

            if ($covers) {
                $userIds[(int) $assignment->user_id] = true;
            }
        }

        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', array_keys($userIds))
            ->whereNull('deactivated_at')
            ->get()
            ->map(static fn (User $user): ResolvedRecipient => ResolvedRecipient::fromUser($user))
            ->values()
            ->all();
    }
}
