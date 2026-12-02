<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Enums\Portal;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;

final class UserListQuery
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @param  array{
     *     search?: string|null,
     *     status?: string|null,
     *     role_uuid?: string|null,
     *     branch_uuid?: string|null,
     *     portal?: string|null,
     * }  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = User::query()
            ->with(['roleAssignments.role', 'preferredBranch'])
            ->whereNotNull('organization_id')
            ->orderBy('name');

        if (($filters['search'] ?? '') !== '') {
            $term = '%'.addcslashes((string) $filters['search'], '%_\\').'%';
            $query->where(static function (Builder $inner) use ($term): void {
                $inner->where('name', 'like', $term)
                    ->orWhere('name_ur', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('mobile_e164', 'like', $term);
            });
        }

        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $query->where('status', UserStatus::from($filters['status']));
        }

        if (is_string($filters['role_uuid'] ?? null) && $filters['role_uuid'] !== '') {
            $roleId = Role::query()->where('uuid', $filters['role_uuid'])->value('id');
            if (is_numeric($roleId)) {
                $roleId = (int) $roleId;
                $query->whereHas('roleAssignments', static function (Builder $assignments) use ($roleId): void {
                    $assignments->where('role_id', $roleId)->whereNull('ends_on');
                });
            }
        }

        if (is_string($filters['branch_uuid'] ?? null) && $filters['branch_uuid'] !== '') {
            $branchId = Branch::query()->where('uuid', $filters['branch_uuid'])->value('id');
            if (is_numeric($branchId)) {
                $query->where('preferred_branch_id', (int) $branchId);
            }
        }

        if (is_string($filters['portal'] ?? null) && $filters['portal'] !== '') {
            $portal = Portal::from($filters['portal']);
            $query->where('preferred_portal', $portal->value);
        }

        if ($this->tenantContext->activeBranchId !== null && ! $this->tenantContext->isAllBranchesMode()) {
            $branchId = $this->tenantContext->activeBranchId;
            $query->where(static function (Builder $inner) use ($branchId): void {
                $inner->where('preferred_branch_id', $branchId)
                    ->orWhereHas('roleAssignments', static fn (Builder $assignments): Builder => $assignments
                        ->where('scope_type', 'branch')
                        ->where('scope_id', $branchId));
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
