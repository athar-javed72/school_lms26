<?php

declare(strict_types=1);

namespace Modules\Core\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Tenancy\TenantContext;

abstract class BasePolicy
{
    public function __construct(
        protected readonly PermissionChecker $permissions,
        protected readonly TenantContext $tenantContext,
        protected readonly AssignedScopeRegistry $assignedScopes,
    ) {}

    public function allows(Authenticatable $user, string $key, ?object $record = null): bool
    {
        if ($record !== null) {
            $institutionScope = $this->institutionScope();
            if ($institutionScope->isInstitutionOnlyRecord($record)) {
                if (! $this->recordMatchesOrganization($user, $record)) {
                    return false;
                }

                return $institutionScope->allowsRecord($user, $key, $record);
            }
        }

        $branchId = $this->recordBranchId($record);

        if (! $this->permissions->can($user, $key, $branchId)) {
            return false;
        }

        if ($record === null) {
            return true;
        }

        if (! $this->recordMatchesOrganization($user, $record)) {
            return false;
        }

        $visibility = $this->permissions->visibility($user, $key, $branchId);

        if ($visibility === null) {
            return false;
        }

        return $this->recordWithinVisibility($user, $record, $visibility, $key);
    }

    protected function recordWithinVisibility(
        Authenticatable $user,
        object $record,
        VisibilityLevel $visibility,
        string $key,
    ): bool {
        $institutionScope = $this->institutionScope();
        if ($institutionScope->isInstitutionOnlyRecord($record)) {
            return $institutionScope->allowsRecord($user, $key, $record);
        }

        $userId = $this->userId($user);
        $organizationId = $this->userOrganizationId($user);

        return match ($visibility) {
            VisibilityLevel::Organization => $this->recordOrganizationId($record) === $organizationId,
            VisibilityLevel::Institution => $this->recordInstitutionCovered($record),
            VisibilityLevel::Branch => $this->recordBranchCovered($record),
            VisibilityLevel::Assigned => $this->recordIsAssigned($user, $record, $key),
            VisibilityLevel::Own => $this->recordIsOwn($userId, $record),
        };
    }

    protected function institutionScope(): InstitutionScope
    {
        return new InstitutionScope($this->permissions, $this->assignedScopes);
    }

    protected function recordIsOwn(int $userId, object $record): bool
    {
        foreach (['user_id', 'created_by', 'subject_user_id', 'owner_user_id'] as $attribute) {
            if ($this->attributeEquals($record, $attribute, $userId)) {
                return true;
            }
        }

        return false;
    }

    protected function recordIsAssigned(Authenticatable $user, object $record, string $key): bool
    {
        $resource = $this->resourceFromKey($key);
        $resolver = $this->assignedScopes->resolver($resource);

        if ($resolver === null) {
            if ($this->assignedScopes->allowsBranchView($key)) {
                return $this->recordBranchCovered($record);
            }

            return false;
        }

        if (! $record instanceof Model) {
            return false;
        }

        $query = $record->newQuery()->whereKey($record->getKey());
        $resolver($user, $query);

        return $query->exists();
    }

    protected function recordBranchCovered(object $record): bool
    {
        $branchId = $this->attributeInt($record, 'branch_id');

        // Organization-level records without branch_id are visible under branch scope
        // once the permission itself resolved for the active context.
        if ($branchId === null) {
            return $this->tenantContext->allowedBranchIds !== []
                || $this->tenantContext->isAllBranchesMode();
        }

        return in_array($branchId, $this->tenantContext->allowedBranchIds, true);
    }

    protected function recordInstitutionCovered(object $record): bool
    {
        $institutionId = $this->attributeInt($record, 'institution_id');

        if ($institutionId !== null) {
            return in_array($institutionId, $this->tenantContext->institutionIds, true);
        }

        return $this->recordBranchCovered($record);
    }

    protected function recordMatchesOrganization(Authenticatable $user, object $record): bool
    {
        $userOrg = $this->userOrganizationId($user);
        $recordOrg = $this->recordOrganizationId($record);

        if ($userOrg === null || $recordOrg === null) {
            return false;
        }

        return $userOrg === $recordOrg;
    }

    protected function recordOrganizationId(object $record): ?int
    {
        return $this->attributeInt($record, 'organization_id');
    }

    protected function recordBranchId(?object $record): ?int
    {
        if ($record === null) {
            return $this->tenantContext->activeBranchId;
        }

        return $this->attributeInt($record, 'branch_id') ?? $this->tenantContext->activeBranchId;
    }

    protected function userId(Authenticatable $user): int
    {
        $id = $user->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }

    protected function userOrganizationId(Authenticatable $user): ?int
    {
        if (isset($user->organization_id) && is_numeric($user->organization_id)) {
            return (int) $user->organization_id;
        }

        return $this->tenantContext->organizationId;
    }

    protected function resourceFromKey(string $key): string
    {
        $parts = explode('.', $key);

        return $parts[1] ?? $key;
    }

    protected function attributeInt(object $record, string $attribute): ?int
    {
        if (! isset($record->{$attribute}) || ! is_numeric($record->{$attribute})) {
            return null;
        }

        return (int) $record->{$attribute};
    }

    protected function attributeEquals(object $record, string $attribute, int $value): bool
    {
        return $this->attributeInt($record, $attribute) === $value;
    }
}
