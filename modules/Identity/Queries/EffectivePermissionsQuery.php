<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionResolver;
use Modules\Organization\Models\Branch;

final class EffectivePermissionsQuery
{
    public function __construct(
        private readonly PermissionResolver $permissionResolver,
    ) {}

    /**
     * @return list<array{
     *     module: string,
     *     key: string,
     *     label: string,
     *     visibility: string|null,
     *     source: string,
     *     sensitive: bool,
     *     org_scope_only: bool,
     * }>
     */
    public function forUser(User $target, ?int $branchId): array
    {
        $today = CarbonImmutable::today();
        $organizationId = (int) $target->organization_id;

        $permissions = Permission::query()
            ->where('is_deprecated', false)
            ->orderBy('module')
            ->orderBy('resource')
            ->orderBy('action')
            ->get();

        $assignments = UserRoleAssignment::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $target->id)
            ->with(['role.rolePermissions.permission', 'role'])
            ->get()
            ->filter(static fn (UserRoleAssignment $row): bool => $row->isActiveOn($today));

        $overrides = UserPermissionOverride::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $target->id)
            ->whereNull('revoked_at')
            ->with('permission')
            ->get()
            ->filter(static fn (UserPermissionOverride $row): bool => $row->isActiveAt(CarbonImmutable::now()));

        $denyKeys = $overrides
            ->filter(static fn (UserPermissionOverride $row): bool => $row->effect === PermissionOverrideEffect::Deny)
            ->filter(fn (UserPermissionOverride $row): bool => $this->overrideAppliesToBranch($row, $branchId, $organizationId))
            ->map(static fn (UserPermissionOverride $row): string => (string) $row->permission?->key)
            ->filter()
            ->flip();

        $rows = [];

        foreach ($permissions as $permission) {
            if ($denyKeys->has($permission->key)) {
                continue;
            }

            $visibility = $this->permissionResolver->visibility($target, $permission->key, $branchId);
            if ($visibility === null) {
                continue;
            }

            $source = $this->resolveSource($permission->key, $assignments, $overrides, $branchId, $organizationId);

            $rows[] = [
                'module' => $permission->module,
                'key' => $permission->key,
                'label' => $permission->localizedLabel(),
                'visibility' => $visibility->value,
                'source' => $source,
                'sensitive' => $permission->is_sensitive,
                'org_scope_only' => $permission->org_scope_only,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$a['module'], $a['key']] <=> [$b['module'], $b['key']]);

        return $rows;
    }

    /**
     * @param  Collection<int, UserRoleAssignment>  $assignments
     * @param  Collection<int, UserPermissionOverride>  $overrides
     */
    private function resolveSource(
        string $key,
        Collection $assignments,
        Collection $overrides,
        ?int $branchId,
        int $organizationId,
    ): string {
        foreach ($overrides as $override) {
            if ($override->permission?->key !== $key) {
                continue;
            }
            if ($override->effect !== PermissionOverrideEffect::Grant) {
                continue;
            }
            if (! $this->overrideAppliesToBranch($override, $branchId, $organizationId)) {
                continue;
            }

            return __('identity::screens.effective_permissions.source_override');
        }

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if ($role === null) {
                continue;
            }
            foreach ($role->rolePermissions as $rolePermission) {
                if ($rolePermission->permission?->key !== $key) {
                    continue;
                }
                if ($permission = $rolePermission->permission) {
                    if ($permission->org_scope_only && $assignment->scope_type !== ScopeType::Organization) {
                        continue;
                    }
                }
                if (! $this->assignmentAppliesToBranch($assignment, $branchId, $organizationId)) {
                    continue;
                }

                return __('identity::screens.effective_permissions.source_role', [
                    'role' => $role->localizedName(),
                ]);
            }
        }

        return __('identity::screens.effective_permissions.source_unknown');
    }

    private function overrideAppliesToBranch(
        UserPermissionOverride $override,
        ?int $branchId,
        int $organizationId,
    ): bool {
        return $this->scopeAppliesToBranch($override->scope_type, $override->scope_id, $branchId, $organizationId);
    }

    private function assignmentAppliesToBranch(
        UserRoleAssignment $assignment,
        ?int $branchId,
        int $organizationId,
    ): bool {
        return $this->scopeAppliesToBranch($assignment->scope_type, $assignment->scope_id, $branchId, $organizationId);
    }

    private function scopeAppliesToBranch(
        ScopeType $scopeType,
        ?int $scopeId,
        ?int $branchId,
        int $organizationId,
    ): bool {
        if ($branchId === null) {
            return true;
        }

        return match ($scopeType) {
            ScopeType::Organization => true,
            ScopeType::Institution => $this->branchInInstitution($branchId, $scopeId),
            ScopeType::Branch => $scopeId === null || $scopeId === $branchId,
        };
    }

    private function branchInInstitution(int $branchId, ?int $institutionId): bool
    {
        if ($institutionId === null) {
            return true;
        }

        return Branch::query()
            ->whereKey($branchId)
            ->where('institution_id', $institutionId)
            ->exists();
    }
}