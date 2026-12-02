<?php

declare(strict_types=1);

namespace Modules\Settings\Definitions;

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
            P::perm('settings', 'setting', 'view', 'View settings', 'ترتیبات دیکھیں', P::roles(['org_owner', 'org_admin', 'principal'])),
            P::perm('settings', 'setting', 'update', 'Update settings', 'ترتیبات ترمیم کریں', P::roles(['org_owner', 'org_admin', 'principal'])),

            P::perm('settings', 'branding', 'view', 'View branding', 'برانڈنگ دیکھیں', P::roles(['org_owner', 'org_admin'])),
            P::perm('settings', 'branding', 'create', 'Create branding', 'برانڈنگ بنائیں', P::roles(['org_owner', 'org_admin'])),
            P::perm('settings', 'branding', 'update', 'Update branding', 'برانڈنگ ترمیم کریں', P::roles(['org_owner', 'org_admin'])),

            P::perm('settings', 'language', 'view', 'View language settings', 'زبان کی ترتیبات دیکھیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('settings', 'language', 'create', 'Create language settings', 'زبان کی ترتیبات بنائیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('settings', 'language', 'update', 'Update language settings', 'زبان کی ترتیبات ترمیم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),

            P::perm('settings', 'terminology', 'view', 'View terminology', 'اصطلاحات دیکھیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('settings', 'terminology', 'create', 'Create terminology', 'اصطلاحات بنائیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('settings', 'terminology', 'update', 'Update terminology', 'اصطلاحات ترمیم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
        ]);
    }
}
