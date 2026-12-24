<?php

declare(strict_types=1);

namespace Modules\ImportExport\Definitions;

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
            P::perm(
                'import_export',
                'history',
                'view',
                'View import history',
                'درآمد کی تاریخ دیکھیں',
                P::roles(['org_owner', 'org_admin', 'it_admin', 'principal']),
            ),
        ]);
    }
}
