<?php

declare(strict_types=1);

namespace Modules\Core\Definitions;

use Modules\Core\Support\PermissionDefinitionBuilder as P;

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
            P::perm('core', 'numbering', 'view', 'View numbering sequences', 'نمبرنگ ترتیب دیکھیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('core', 'numbering', 'manage', 'Manage numbering sequences', 'نمبرنگ ترتیب منظم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),

            P::perm('core', 'period_lock', 'view', 'View period locks', 'دورانیہ لاک دیکھیں', P::roles(['org_owner', 'org_admin', 'principal', 'accountant', 'hr_manager'])),
            P::perm('core', 'period_lock', 'lock', 'Lock periods', 'دورانیہ لاک کریں', P::roles(['principal', 'hr_manager', 'accountant'])),
            P::perm('core', 'period_lock', 'unlock', 'Unlock periods', 'دورانیہ کھولیں', P::roles(['org_owner', 'org_admin', 'principal'])),

            P::perm('core', 'pii', 'view_full', 'View full PII', 'مکمل ذاتی معلومات دیکھیں', P::roles(['org_owner', 'org_admin', 'principal', 'branch_manager', 'admission_officer', 'hr_manager']), sensitive: true),

            P::perm('core', 'bulk_operation', 'view', 'View bulk operations', 'بلک آپریشنز دیکھیں', P::roles(['org_admin', 'it_admin'])),
        ]);
    }
}
