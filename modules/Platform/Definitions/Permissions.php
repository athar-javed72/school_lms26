<?php

declare(strict_types=1);

namespace Modules\Platform\Definitions;

use Modules\Core\Enums\Portal;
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
        $sa = P::PLATFORM_SA;
        $support = P::PLATFORM_SUPPORT;
        $billing = P::PLATFORM_BILLING;
        $saSupportBilling = [...$sa, ...$support, ...$billing];
        $saSupport = [...$sa, ...$support];
        $saBilling = [...$sa, ...$billing];

        return P::merge([
            P::perm('platform', 'plan', 'view', 'View plans', 'منصوبے دیکھیں', P::roles([...$sa, ...$billing]), Portal::Platform),
            P::perm('platform', 'plan', 'create', 'Create plans', 'منصوبے بنائیں', P::roles($saBilling), Portal::Platform),
            P::perm('platform', 'plan', 'update', 'Update plans', 'منصوبے ترمیم کریں', P::roles($saBilling), Portal::Platform),
            P::perm('platform', 'plan', 'delete', 'Delete plans', 'منصوبے حذف کریں', P::roles($sa), Portal::Platform),

            P::perm('platform', 'organization', 'view', 'View organizations', 'تنظیمیں دیکھیں', P::roles($saSupportBilling), Portal::Platform),
            P::perm('platform', 'organization', 'create', 'Create organizations', 'تنظیمیں بنائیں', P::roles($sa), Portal::Platform),
            P::perm('platform', 'organization', 'manage', 'Manage organization state', 'تنظیم کی حیثیت بدلیں', P::roles($sa), Portal::Platform),

            P::perm('platform', 'module_entitlement', 'view', 'View module entitlements', 'ماڈیول حقوق دیکھیں', P::roles($saBilling), Portal::Platform),
            P::perm('platform', 'module_entitlement', 'create', 'Grant module entitlements', 'ماڈیول حقوق دیں', P::roles($saBilling), Portal::Platform),
            P::perm('platform', 'module_entitlement', 'update', 'Update module entitlements', 'ماڈیول حقوق ترمیم کریں', P::roles($saBilling), Portal::Platform),

            P::perm('platform', 'support_access', 'view', 'View support access', 'معاون رسائی دیکھیں', P::roles($saSupport), Portal::Platform),
            P::perm('platform', 'support_access', 'create', 'Request support access', 'معاون رسائی کی درخواست', P::roles($saSupport), Portal::Platform),
            P::perm('platform', 'support_access', 'impersonate', 'Impersonate with grant', 'گرانٹ کے ساتھ نمائندگی', P::roles($saSupport), Portal::Platform),

            P::perm('platform', 'announcement', 'view', 'View platform announcements', 'اعلانات دیکھیں', P::roles($sa), Portal::Platform),
            P::perm('platform', 'announcement', 'create', 'Create platform announcements', 'اعلانات بنائیں', P::roles($sa), Portal::Platform),
            P::perm('platform', 'announcement', 'delete', 'Delete platform announcements', 'اعلانات حذف کریں', P::roles($sa), Portal::Platform),
            P::perm('platform', 'announcement', 'publish', 'Publish platform announcements', 'اعلانات شائع کریں', P::roles($sa), Portal::Platform),

            P::perm('platform', 'audit', 'view', 'View platform audit', 'پلیٹ فارم آڈٹ دیکھیں', P::roles($sa), Portal::Platform, sensitive: true),

            P::perm('platform', 'usage', 'view', 'View platform usage', 'استعمال دیکھیں', P::roles($saBilling), Portal::Platform),
            P::perm('platform', 'usage', 'export', 'Export platform usage', 'استعمال برآمد کریں', P::roles($saBilling), Portal::Platform),

            P::perm('platform', 'support_access', 'approve', 'Approve support access', 'معاون رسائی منظور کریں', P::roles(['org_owner']), Portal::App, orgScopeOnly: true),
            P::perm('platform', 'support_access', 'reject', 'Reject support access', 'معاون رسائی مسترد کریں', P::roles(['org_owner']), Portal::App, orgScopeOnly: true),
        ]);
    }
}
