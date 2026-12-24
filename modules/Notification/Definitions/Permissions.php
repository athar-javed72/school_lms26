<?php

declare(strict_types=1);

namespace Modules\Notification\Definitions;

use Modules\Core\Support\PermissionDefinitionBuilder as P;

final class Permissions
{
    /**
     * D05 5.7.5 notification permissions.
     *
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
        $owners = P::roles(['org_owner', 'org_admin']);
        $providerEditors = P::roles(['org_owner', 'org_admin', 'it_admin']);
        $providerTesters = P::roles(['org_admin', 'it_admin']);
        $logViewers = P::roles(['org_owner', 'org_admin', 'it_admin', 'principal']);
        $logExporters = P::roles(['org_owner', 'org_admin', 'it_admin']);
        $mgt = P::roles(P::MGT);
        $publishers = P::roles(['org_owner', 'org_admin', 'principal', 'vice_principal', 'branch_manager']);

        return P::merge([
            P::perm('notification', 'template', 'view', 'View notification templates', 'اطلاعی سانچے دیکھیں', $owners),
            P::perm('notification', 'template', 'create', 'Create notification templates', 'اطلاعی سانچے بنائیں', $owners),
            P::perm('notification', 'template', 'update', 'Update notification templates', 'اطلاعی سانچے تازہ کریں', $owners),
            P::perm('notification', 'template', 'delete', 'Reset notification templates', 'اطلاعی سانچے اصل حالت پر لائیں', $owners),

            P::perm('notification', 'rule', 'view', 'View notification rules', 'اطلاعی اصول دیکھیں', $owners),
            P::perm('notification', 'rule', 'create', 'Create notification rules', 'اطلاعی اصول بنائیں', $owners),
            P::perm('notification', 'rule', 'update', 'Update notification rules', 'اطلاعی اصول تازہ کریں', $owners),
            P::perm('notification', 'rule', 'delete', 'Delete notification rules', 'اطلاعی اصول حذف کریں', $owners),

            P::perm('notification', 'provider', 'view', 'View message providers', 'پیغام فراہم کنندگان دیکھیں', $providerEditors, sensitive: true),
            P::perm('notification', 'provider', 'create', 'Add message providers', 'پیغام فراہم کنندگان شامل کریں', $providerEditors, sensitive: true),
            P::perm('notification', 'provider', 'update', 'Update message providers', 'پیغام فراہم کنندگان تازہ کریں', $providerEditors, sensitive: true),
            P::perm('notification', 'provider', 'delete', 'Delete message providers', 'پیغام فراہم کنندگان حذف کریں', $owners, sensitive: true),
            P::perm('notification', 'provider', 'manage', 'Send test messages through providers', 'فراہم کنندگان سے آزمائشی پیغام بھیجیں', $providerTesters, sensitive: true),

            P::perm('notification', 'delivery_log', 'view', 'View message delivery log', 'پیغام ترسیل کا ریکارڈ دیکھیں', $logViewers),
            P::perm('notification', 'delivery_log', 'export', 'Export message delivery log', 'پیغام ترسیل کا ریکارڈ برآمد کریں', $logExporters),

            P::perm('notification', 'broadcast', 'create', 'Prepare broadcasts', 'عمومی پیغام تیار کریں', $mgt),
            P::perm('notification', 'broadcast', 'publish', 'Send broadcasts', 'عمومی پیغام بھیجیں', $publishers),
        ]);
    }
}
