<?php

declare(strict_types=1);

namespace Modules\Approval\Definitions;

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
        $mgt = P::roles(['org_owner', 'org_admin', 'principal', 'vice_principal', 'branch_manager']);
        $workflowEditors = P::roles(['org_owner', 'org_admin']);
        $workflowViewers = P::roles(['org_owner', 'org_admin', 'principal']);
        $bulkApprovers = P::roles(['org_owner', 'principal', 'hr_manager']);
        $delegationAdmins = P::roles(['org_admin']);

        return P::merge([
            P::perm('approval', 'workflow', 'view', 'View approval workflows', 'منظوری ورک فلو دیکھیں', $workflowViewers),
            P::perm('approval', 'workflow', 'create', 'Create approval workflows', 'منظوری ورک فلو بنائیں', $workflowEditors),
            P::perm('approval', 'workflow', 'update', 'Update approval workflows', 'منظوری ورک فلو تازہ کریں', $workflowEditors),
            P::perm('approval', 'workflow', 'delete', 'Delete approval workflows', 'منظوری ورک فلو حذف کریں', $workflowEditors),

            P::perm('approval', 'request', 'view', 'View all approval requests', 'تمام منظوری درخواستیں دیکھیں', $mgt),
            P::perm('approval', 'request', 'approve', 'Bulk approve requests', 'درخواستوں کی بلک منظوری', $bulkApprovers),

            P::perm('approval', 'delegation', 'view', 'View approval delegations', 'منظوری تفویض دیکھیں', $delegationAdmins),
            P::perm('approval', 'delegation', 'create', 'Create approval delegations for others', 'دوسروں کے لیے منظوری تفویض بنائیں', $delegationAdmins),
            P::perm('approval', 'delegation', 'delete', 'Revoke approval delegations for others', 'دوسروں کی منظوری تفویض منسوخ کریں', $delegationAdmins),
        ]);
    }
}
