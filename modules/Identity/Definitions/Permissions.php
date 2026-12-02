<?php

declare(strict_types=1);

namespace Modules\Identity\Definitions;

use Modules\Identity\Support\PermissionDefinitionBuilder as P;

final class Permissions
{
    /**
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
    public static function definitions(): array
    {
        return P::merge([
            P::perm('identity', 'user', 'view', 'View users', 'صارفین دیکھیں', P::roles(['org_owner', 'org_admin', 'principal', 'branch_manager', 'it_admin', 'hr_manager'])),
            P::perm('identity', 'user', 'create', 'Create users', 'صارفین بنائیں', P::roles(['org_owner', 'org_admin', 'it_admin', 'hr_manager'])),
            P::perm('identity', 'user', 'update', 'Update users', 'صارفین ترمیم کریں', P::roles(['org_owner', 'org_admin', 'it_admin', 'hr_manager'])),
            P::perm('identity', 'user', 'delete', 'Deactivate users', 'صارفین غیرفعال کریں', P::roles(['org_owner', 'org_admin', 'it_admin'])),
            P::perm('identity', 'user', 'export', 'Export users', 'صارفین برآمد کریں', P::roles(['org_owner', 'org_admin', 'it_admin'])),
            P::perm('identity', 'user', 'import', 'Import users', 'صارفین درآمد کریں', P::roles(['org_owner', 'org_admin', 'it_admin'])),
            P::perm('identity', 'user', 'manage', 'Manage user security', 'صارف سیکیورٹی منظم کریں', P::roles(['org_admin', 'it_admin'])),

            P::perm('identity', 'role', 'view', 'View roles', 'کردار دیکھیں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true, orgScopeOnly: true),
            P::perm('identity', 'role', 'create', 'Create roles', 'کردار بنائیں', P::roles(['org_owner', 'org_admin']), sensitive: true, orgScopeOnly: true),
            P::perm('identity', 'role', 'update', 'Update roles', 'کردار ترمیم کریں', P::roles(['org_owner', 'org_admin']), sensitive: true, orgScopeOnly: true),
            P::perm('identity', 'role', 'delete', 'Delete roles', 'کردار حذف کریں', P::roles(['org_owner', 'org_admin']), sensitive: true, orgScopeOnly: true),

            P::perm('identity', 'role_assignment', 'view', 'View role assignments', 'کردار تقرریاں دیکھیں', P::roles(['org_owner', 'org_admin', 'principal', 'it_admin']), sensitive: true),
            P::perm('identity', 'role_assignment', 'assign', 'Assign and revoke roles', 'کردار تقرریں دیں', P::roles(['org_owner', 'org_admin', 'principal']), sensitive: true),

            P::perm('identity', 'permission_override', 'view', 'View permission overrides', 'اختیار اووررائیڈز دیکھیں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true),
            P::perm('identity', 'permission_override', 'create', 'Grant permission overrides', 'اختیار اووررائیڈز دیں', P::roles(['org_owner', 'org_admin']), sensitive: true),
            P::perm('identity', 'permission_override', 'update', 'Update permission overrides', 'اختیار اووررائیڈز ترمیم کریں', P::roles(['org_owner', 'org_admin']), sensitive: true),
            P::perm('identity', 'permission_override', 'delete', 'Revoke permission overrides', 'اختیار اووررائیڈز ختم کریں', P::roles(['org_owner', 'org_admin']), sensitive: true),

            P::perm('identity', 'effective_permission', 'view', 'View effective permissions', 'مؤثر اختیارات دیکھیں', P::roles(['org_owner', 'org_admin', 'it_admin'])),

            P::perm('identity', 'session', 'manage', 'Manage other users\' sessions', 'دوسروں کے سیشن منظم کریں', P::roles(['org_admin', 'it_admin'])),

            P::perm('identity', 'api_token', 'view', 'View API tokens', 'API ٹوکنز دیکھیں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true, orgScopeOnly: true),
            P::perm('identity', 'api_token', 'create', 'Create API tokens', 'API ٹوکنز بنائیں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true, orgScopeOnly: true),
            P::perm('identity', 'api_token', 'update', 'Update API tokens', 'API ٹوکنز ترمیم کریں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true, orgScopeOnly: true),
            P::perm('identity', 'api_token', 'delete', 'Delete API tokens', 'API ٹوکنز حذف کریں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true, orgScopeOnly: true),

            P::perm('identity', 'trusted_device', 'view', 'View trusted devices', 'قابلِ اعتماد آلات دیکھیں', P::roles(['it_admin', 'hr_manager', 'org_admin'])),
            P::perm('identity', 'trusted_device', 'delete', 'Remove trusted devices', 'قابلِ اعتماد آلات ہٹائیں', P::roles(['it_admin', 'hr_manager', 'org_admin'])),
        ]);
    }
}
