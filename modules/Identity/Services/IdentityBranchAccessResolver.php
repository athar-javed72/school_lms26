<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Contracts\Authorization\BranchAccessResolver;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;

final class IdentityBranchAccessResolver implements BranchAccessResolver
{
    public function allowedBranchIds(Authenticatable $user): array
    {
        if (! $user instanceof User || $user->organization_id === null) {
            return [];
        }

        $today = CarbonImmutable::today();
        $branchIds = [];

        $assignments = UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $user->organization_id)
            ->get();

        foreach ($assignments as $assignment) {
            if (! $assignment->isActiveOn($today)) {
                continue;
            }

            match ($assignment->scope_type) {
                ScopeType::Organization => $branchIds = [...$branchIds, ...$this->organizationBranchIds((int) $user->organization_id)],
                ScopeType::Institution => $branchIds = [...$branchIds, ...$this->institutionBranchIds((int) $assignment->scope_id)],
                ScopeType::Branch => $assignment->scope_id !== null
                    ? $branchIds[] = (int) $assignment->scope_id
                    : null,
            };
        }

        $unique = array_values(array_unique(array_map('intval', $branchIds)));
        sort($unique);

        return $unique;
    }

    public function allowedInstitutionIds(Authenticatable $user): array
    {
        if (! $user instanceof User || $user->organization_id === null) {
            return [];
        }

        $today = CarbonImmutable::today();
        $institutionIds = [];

        $assignments = UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $user->organization_id)
            ->get();

        foreach ($assignments as $assignment) {
            if (! $assignment->isActiveOn($today)) {
                continue;
            }

            if ($assignment->scope_type === ScopeType::Institution && $assignment->scope_id !== null) {
                $institutionIds[] = (int) $assignment->scope_id;
            }
        }

        $unique = array_values(array_unique($institutionIds));
        sort($unique);

        return $unique;
    }

    public function widestScopeType(Authenticatable $user): ?ScopeType
    {
        if (! $user instanceof User || $user->organization_id === null) {
            return null;
        }

        $today = CarbonImmutable::today();
        $widest = null;
        $widestRank = 0;

        $assignments = UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $user->organization_id)
            ->get();

        foreach ($assignments as $assignment) {
            if (! $assignment->isActiveOn($today)) {
                continue;
            }

            $rank = match ($assignment->scope_type) {
                ScopeType::Organization => 3,
                ScopeType::Institution => 2,
                ScopeType::Branch => 1,
            };

            if ($rank > $widestRank) {
                $widestRank = $rank;
                $widest = $assignment->scope_type;
            }
        }

        return $widest;
    }

    /**
     * @return list<int>
     */
    private function organizationBranchIds(int $organizationId): array
    {
        return Tenancy::bypass(
            static fn (): array => Branch::query()
                ->where('organization_id', $organizationId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all(),
            'Resolve organization branch ids for branch access.',
        );
    }

    /**
     * @return list<int>
     */
    private function institutionBranchIds(int $institutionId): array
    {
        return Tenancy::bypass(
            static fn (): array => Branch::query()
                ->where('institution_id', $institutionId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all(),
            'Resolve institution branch ids for branch access.',
        );
    }
}
