<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Modules\Core\Enums\Portal;

/**
 * Shared builder for module Definitions/Permissions.php files.
 */
final class PermissionDefinitionBuilder
{
    /** @var list<string> */
    public const MGT = [
        'org_owner',
        'org_admin',
        'principal',
        'vice_principal',
        'branch_manager',
    ];

    /** @var list<string> */
    public const STAFF = [
        'org_owner',
        'org_admin',
        'principal',
        'vice_principal',
        'branch_manager',
        'hod',
        'academic_coordinator',
        'class_teacher',
        'subject_teacher',
        'accountant',
        'cashier',
        'hr_manager',
        'librarian',
        'exam_controller',
        'admission_officer',
        'receptionist',
        'transport_manager',
        'transport_staff',
        'it_admin',
        'support_staff',
    ];

    /** @var list<string> */
    public const PLATFORM_SA = ['platform_super_admin'];

    /** @var list<string> */
    public const PLATFORM_BILLING = ['platform_billing'];

    /** @var list<string> */
    public const PLATFORM_SUPPORT = ['platform_support'];

    /**
     * @param  array<string, string|null>  $defaultTemplateRoles
     * @return array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }
     */
    public static function perm(
        string $module,
        string $resource,
        string $action,
        string $labelEn,
        string $labelUr,
        array $defaultTemplateRoles,
        Portal $portal = Portal::App,
        bool $sensitive = false,
        bool $orgScopeOnly = false,
        string $release = 'R1',
    ): array {
        $key = "{$module}.{$resource}.{$action}";

        $allowedScopes = match (true) {
            $orgScopeOnly => ['organization'],
            $portal === Portal::Platform => ['organization'],
            default => ['organization', 'institution', 'branch'],
        };

        return [
            'key' => $key,
            'module' => $module,
            'resource' => $resource,
            'action' => $action,
            'label_en' => $labelEn,
            'label_ur' => $labelUr,
            'is_sensitive' => $sensitive,
            'allowed_scope_types' => $allowedScopes,
            'portal' => $portal->value,
            'release' => $release,
            'org_scope_only' => $orgScopeOnly,
            'default_template_roles' => $defaultTemplateRoles,
        ];
    }

    /**
     * @param  list<string>  $slugs
     * @return array<string, string|null>
     */
    public static function roles(array $slugs, ?string $visibility = null): array
    {
        return array_fill_keys($slugs, $visibility);
    }

    /**
     * @param  list<array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }>  $parts
     * @return list<array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }>
     */
    public static function merge(array $parts): array
    {
        return $parts;
    }
}
