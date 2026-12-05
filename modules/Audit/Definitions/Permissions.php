<?php

declare(strict_types=1);

namespace Modules\Audit\Definitions;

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
            P::perm('audit', 'log', 'view', 'View audit log', 'آڈٹ لاگ دیکھیں', P::roles(['org_owner', 'org_admin', 'it_admin', 'principal']), sensitive: true),
            P::perm('audit', 'log', 'export', 'Export audit log', 'آڈٹ لاگ برآمد کریں', P::roles(['org_owner', 'it_admin']), sensitive: true),

            P::perm('audit', 'record_history', 'view', 'View record history', 'ریکارڈ تاریخ دیکھیں', P::roles([...P::MGT, 'accountant', 'hr_manager', 'exam_controller'])),
            P::perm('audit', 'login_history', 'view', 'View login history', 'لاگ ان کی تاریخ دیکھیں', P::roles(['org_owner', 'org_admin', 'it_admin']), sensitive: true),
        ]);
    }
}
