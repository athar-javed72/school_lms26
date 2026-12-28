<?php

declare(strict_types=1);

namespace Modules\Core\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Tenancy\BelongsToBranch;

/**
 * Single DEC-340 implementation for records owned by an institution without branch_id.
 *
 * A user matches a record with institution_id and no branch_id when they hold the
 * permission key via an organization-scope grant, an institution-scope grant for that
 * institution, or a branch-scope grant on at least one branch of that institution.
 * Rows with institution_id NULL keep existing behaviour.
 */
final class InstitutionScope
{
    public function __construct(
        private readonly PermissionChecker $permissions,
        private readonly AssignedScopeRegistry $assignedScopes,
    ) {}

    public function isInstitutionOnlyRecord(object $record): bool
    {
        $institutionId = $this->attributeInt($record, 'institution_id');
        if ($institutionId === null) {
            return false;
        }

        return $this->attributeInt($record, 'branch_id') === null;
    }

    public function modelIsInstitutionOnly(Model $model): bool
    {
        if (! array_key_exists('institution_id', $model->getCasts())) {
            return false;
        }

        return ! in_array(BelongsToBranch::class, class_uses_recursive($model), true)
            && ! array_key_exists('branch_id', $model->getCasts());
    }

    /**
     * @return list<int>|null null means unrestricted across the organization; [] means none.
     */
    public function allowedInstitutionIds(Authenticatable $user, string $key): ?array
    {
        return $this->permissions->grantedInstitutionIds(
            user: $user,
            key: $key,
            includeAssignedAndOwn: $this->assignedScopes->allowsInstitutionView($key),
        );
    }

    public function hasAnyGrant(Authenticatable $user, string $key): bool
    {
        $ids = $this->allowedInstitutionIds($user, $key);

        return $ids === null || $ids !== [];
    }

    public function allowsInstitution(Authenticatable $user, string $key, int $institutionId): bool
    {
        $ids = $this->allowedInstitutionIds($user, $key);

        return $ids === null || in_array($institutionId, $ids, true);
    }

    public function allowsRecord(Authenticatable $user, string $key, object $record): bool
    {
        $institutionId = $this->attributeInt($record, 'institution_id');
        if ($institutionId === null) {
            return false;
        }

        return $this->allowsInstitution($user, $key, $institutionId);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyToQuery(Builder $query, Authenticatable $user, string $key): Builder
    {
        $ids = $this->allowedInstitutionIds($user, $key);

        if ($ids === null) {
            return $query;
        }

        if ($ids === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn($query->getModel()->getTable().'.institution_id', $ids);
    }

    private function attributeInt(object $record, string $attribute): ?int
    {
        if (! isset($record->{$attribute}) || ! is_numeric($record->{$attribute})) {
            return null;
        }

        return (int) $record->{$attribute};
    }
}
