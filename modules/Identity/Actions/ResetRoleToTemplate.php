<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Definitions\RoleTemplates;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Services\PermissionCache;

final class ResetRoleToTemplate
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly PermissionCache $permissionCache,
    ) {}

    public function execute(Role $role, string $reason): Role
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($role, $reason): Role {
            if ($role->is_locked) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.locked_role',
                    translationKey: 'identity::errors.locked_role',
                );
            }

            $templateSlug = $role->template_slug ?? $role->slug;
            $templateMeta = collect(RoleTemplates::tenant())
                ->firstWhere('slug', $templateSlug);

            $before = $role->rolePermissions()
                ->pluck('visibility', 'permission_id')
                ->map(static fn ($v) => $v instanceof VisibilityLevel ? $v->value : $v)
                ->all();

            RolePermission::query()->where('role_id', $role->id)->delete();

            if ($templateSlug === 'org_owner') {
                $appPermissions = Permission::query()
                    ->where('is_deprecated', false)
                    ->where('portal', Portal::App)
                    ->get();

                foreach ($appPermissions as $permission) {
                    RolePermission::query()->create([
                        'role_id' => $role->id,
                        'permission_id' => $permission->id,
                        'visibility' => VisibilityLevel::Organization,
                    ]);
                }
            } else {
                $permissions = Permission::query()
                    ->where('is_deprecated', false)
                    ->get();

                foreach ($permissions as $permission) {
                    if ($permission->portal !== Portal::App) {
                        continue;
                    }

                    $visibilityOverride = $permission->default_template_roles[$templateSlug] ?? null;
                    if ($visibilityOverride === null && $templateSlug !== $role->slug) {
                        continue;
                    }

                    if (! array_key_exists($templateSlug, $permission->default_template_roles)) {
                        continue;
                    }

                    $visibility = is_string($visibilityOverride) && $visibilityOverride !== ''
                        ? VisibilityLevel::from($visibilityOverride)
                        : null;

                    RolePermission::query()->create([
                        'role_id' => $role->id,
                        'permission_id' => $permission->id,
                        'visibility' => $visibility,
                    ]);
                }
            }

            $role->is_customized = false;
            if ($templateMeta !== null) {
                $role->template_version = $templateMeta['template_version'];
            }
            $role->save();

            $role->unsetRelation('rolePermissions');
            $after = $role->rolePermissions()
                ->get()
                ->mapWithKeys(static fn (RolePermission $row): array => [
                    $row->permission_id => $row->visibility?->value,
                ])
                ->all();

            $this->permissionCache->bumpOrgRoleVersion();

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.role.template_reset',
                module: 'identity',
                auditableType: 'role',
                auditableId: (int) $role->id,
                auditableUuid: $role->uuid,
                oldValues: ['permissions' => $before],
                newValues: ['permissions' => $after, 'is_customized' => false],
                reason: $reason,
                metadata: [
                    'organization_id' => $role->organization_id,
                    'template_slug' => $templateSlug,
                ],
            ));

            PermissionsChanged::dispatch(
                $role->organization_id !== null ? (int) $role->organization_id : null,
                null,
                (int) $role->id,
            );

            return $role->fresh(['rolePermissions']) ?? $role;
        });
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if (mb_strlen($trimmed) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'identity.reason_required',
                translationKey: 'identity::errors.reason_required',
            );
        }

        return $trimmed;
    }
}
