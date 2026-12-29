<?php

declare(strict_types=1);

namespace Modules\Core\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Support\Authorization\InstitutionScope;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\TenantContext;

trait HasVisibilityScope
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, Authenticatable $user, string $key): Builder
    {
        /** @var PermissionChecker $permissions */
        $permissions = app(PermissionChecker::class);
        /** @var TenantContext $context */
        $context = app(TenantContext::class);
        /** @var AssignedScopeRegistry $assignedScopes */
        $assignedScopes = app(AssignedScopeRegistry::class);

        $institutionScope = new InstitutionScope($permissions, $assignedScopes);
        if ($institutionScope->modelIsInstitutionOnly($query->getModel())) {
            return $institutionScope->applyToQuery($query, $user, $key);
        }

        $branchId = $context->activeBranchId;
        $visibility = $permissions->visibility($user, $key, $branchId);

        if ($visibility === null || ! $permissions->can($user, $key, $branchId)) {
            return $query->whereRaw('1 = 0');
        }

        return match ($visibility) {
            VisibilityLevel::Organization => $query,
            VisibilityLevel::Institution => $this->applyInstitutionVisibility($query, $context),
            VisibilityLevel::Branch => $this->applyBranchVisibility($query, $context),
            VisibilityLevel::Assigned => $this->applyAssignedVisibility($query, $user, $key, $assignedScopes, $context),
            VisibilityLevel::Own => $this->applyOwnVisibility($query, $user),
        };
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    private function applyInstitutionVisibility(Builder $query, TenantContext $context): Builder
    {
        if ($context->institutionIds === []) {
            return $query->whereRaw('1 = 0');
        }

        if (array_key_exists('institution_id', $query->getModel()->getCasts())) {
            return $query->whereIn($query->getModel()->getTable().'.institution_id', $context->institutionIds);
        }

        return $this->applyBranchVisibility($query, $context);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    private function applyBranchVisibility(Builder $query, TenantContext $context): Builder
    {
        $usesBranch = in_array(BelongsToBranch::class, class_uses_recursive($query->getModel()), true)
            || array_key_exists('branch_id', $query->getModel()->getCasts());

        if (! $usesBranch) {
            return $query;
        }

        if ($context->allowedBranchIds === []) {
            return $query->whereRaw('1 = 0');
        }

        if ($context->activeBranchId !== null) {
            return $query->where($query->getModel()->getTable().'.branch_id', $context->activeBranchId);
        }

        return $query->whereIn($query->getModel()->getTable().'.branch_id', $context->allowedBranchIds);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    private function applyAssignedVisibility(
        Builder $query,
        Authenticatable $user,
        string $key,
        AssignedScopeRegistry $assignedScopes,
        TenantContext $context,
    ): Builder {
        $parts = explode('.', $key);
        $resource = $parts[1] ?? $key;
        $resolver = $assignedScopes->resolver($resource);

        if ($resolver === null) {
            if ($assignedScopes->allowsBranchView($key)) {
                return $this->applyBranchVisibility($query, $context);
            }

            return $query->whereRaw('1 = 0');
        }

        $this->applyBranchVisibility($query, $context);
        $resolver($user, $query);

        return $query;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    private function applyOwnVisibility(Builder $query, Authenticatable $user): Builder
    {
        $userId = $user->getAuthIdentifier();
        $id = is_numeric($userId) ? (int) $userId : 0;
        $table = $query->getModel()->getTable();

        return $query->where(static function (Builder $inner) use ($table, $id): void {
            $inner->where("{$table}.user_id", $id)
                ->orWhere("{$table}.created_by", $id);
        });
    }
}
