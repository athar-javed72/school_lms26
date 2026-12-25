<?php

declare(strict_types=1);

namespace Modules\Document\Definitions;

use Modules\Core\Support\PermissionDefinitionBuilder as P;

/**
 * Document permissions per D05 5.7.5.
 */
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
                'document',
                'template',
                'view',
                'View document templates',
                'دستاویزی سانچے دیکھیں',
                P::roles(['org_owner', 'org_admin', 'principal']),
            ),
            P::perm(
                'document',
                'template',
                'create',
                'Create document templates',
                'دستاویزی سانچے بنائیں',
                P::roles(['org_owner', 'org_admin']),
            ),
            P::perm(
                'document',
                'template',
                'update',
                'Update document templates',
                'دستاویزی سانچوں میں ترمیم کریں',
                P::roles(['org_owner', 'org_admin']),
            ),
            P::perm(
                'document',
                'template',
                'delete',
                'Delete document templates',
                'دستاویزی سانچے حذف کریں',
                P::roles(['org_owner', 'org_admin']),
            ),
            P::perm(
                'document',
                'issued',
                'view',
                'View issued documents register',
                'جاری شدہ دستاویزات کا رجسٹر دیکھیں',
                P::roles(array_merge(P::MGT, ['admission_officer'])),
            ),
            P::perm(
                'document',
                'issued',
                'issue',
                'Issue and reissue documents',
                'دستاویزات جاری اور دوبارہ جاری کریں',
                P::roles(['principal', 'branch_manager']),
            ),
            P::perm(
                'document',
                'issued',
                'manage',
                'Revoke issued documents',
                'جاری شدہ دستاویزات منسوخ کریں',
                P::roles(['org_owner', 'principal']),
            ),
        ]);
    }
}
