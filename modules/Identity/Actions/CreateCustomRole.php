<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;

final class CreateCustomRole
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function execute(
        string $name,
        ?string $nameUr = null,
        ?Role $template = null,
        ?string $description = null,
        Portal $portal = Portal::App,
        VisibilityLevel $defaultVisibility = VisibilityLevel::Branch,
    ): Role {
        return DB::transaction(function () use (
            $name,
            $nameUr,
            $template,
            $description,
            $portal,
            $defaultVisibility,
        ): Role {
            $slug = $this->uniqueSlug($name);

            $role = Role::query()->create([
                'slug' => $slug,
                'name' => $name,
                'name_ur' => $nameUr,
                'portal' => $portal,
                'template_slug' => $template !== null ? ($template->template_slug ?? $template->slug) : null,
                'template_version' => $template !== null ? $template->template_version : null,
                'is_customized' => true,
                'is_locked' => false,
                'default_visibility' => $template !== null ? $template->default_visibility : $defaultVisibility,
                'requires_two_factor' => $template !== null ? $template->requires_two_factor : false,
                'description' => $description,
            ]);

            if ($template !== null) {
                $template->loadMissing('rolePermissions');
                foreach ($template->rolePermissions as $rolePermission) {
                    RolePermission::query()->create([
                        'role_id' => $role->id,
                        'permission_id' => $rolePermission->permission_id,
                        'visibility' => $rolePermission->visibility,
                    ]);
                }
            }

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.role.created',
                module: 'identity',
                auditableType: 'role',
                auditableId: (int) $role->id,
                auditableUuid: $role->uuid,
                oldValues: null,
                newValues: [
                    'slug' => $role->slug,
                    'name' => $role->name,
                    'is_customized' => true,
                    'cloned_from' => $template?->slug,
                ],
                reason: null,
                metadata: [
                    'organization_id' => $role->organization_id,
                ],
            ));

            return $role->fresh(['rolePermissions']) ?? $role;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name, '_');
        if ($base === '') {
            $base = 'custom_role';
        }

        $slug = $base;
        $suffix = 1;

        while (Role::query()->where('slug', $slug)->exists()) {
            $slug = $base.'_'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
