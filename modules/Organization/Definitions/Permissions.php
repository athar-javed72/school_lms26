<?php

declare(strict_types=1);

namespace Modules\Organization\Definitions;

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
        $mgt = P::MGT;

        return P::merge([
            P::perm('organization', 'profile', 'view', 'View organization profile', 'تنظیمی پروفائل دیکھیں', P::roles([...$mgt, 'accountant', 'hr_manager', 'it_admin']), orgScopeOnly: true),
            P::perm('organization', 'profile', 'update', 'Update organization profile', 'تنظیمی پروفائل ترمیم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),

            P::perm('organization', 'institution', 'view', 'View institutions', 'ادارے دیکھیں', P::roles([...$mgt, 'it_admin']), orgScopeOnly: true),
            P::perm('organization', 'institution', 'create', 'Create institutions', 'ادارے بنائیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('organization', 'institution', 'update', 'Update institutions', 'ادارے ترمیم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('organization', 'institution', 'delete', 'Delete institutions', 'ادارے حذف کریں', P::roles(['org_owner']), orgScopeOnly: true),

            P::perm('organization', 'branch', 'view', 'View branches', 'شاخیں دیکھیں', P::roles([...$mgt, 'it_admin', 'hr_manager']), orgScopeOnly: true),
            P::perm('organization', 'branch', 'create', 'Create branches', 'شاخیں بنائیں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('organization', 'branch', 'update', 'Update branches', 'شاخیں ترمیم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
            P::perm('organization', 'branch', 'delete', 'Delete branches', 'شاخیں حذف کریں', P::roles(['org_owner']), orgScopeOnly: true),
            P::perm('organization', 'branch', 'manage', 'Deactivate branches', 'شاخیں غیرفعال کریں', P::roles(['org_owner']), orgScopeOnly: true),

            P::perm('organization', 'bank_account', 'view', 'View bank accounts', 'بینک اکاؤنٹس دیکھیں', P::roles(['org_owner', 'org_admin', 'principal', 'accountant'])),
            P::perm('organization', 'bank_account', 'create', 'Create bank accounts', 'بینک اکاؤنٹس بنائیں', P::roles(['org_owner', 'org_admin', 'accountant'])),
            P::perm('organization', 'bank_account', 'update', 'Update bank accounts', 'بینک اکاؤنٹس ترمیم کریں', P::roles(['org_owner', 'org_admin', 'accountant'])),
            P::perm('organization', 'bank_account', 'delete', 'Delete bank accounts', 'بینک اکاؤنٹس حذف کریں', P::roles(['org_owner', 'accountant'])),

            P::perm('organization', 'department', 'view', 'View departments', 'شعبے دیکھیں', P::roles([...$mgt, 'hr_manager', 'hod'])),
            P::perm('organization', 'department', 'create', 'Create departments', 'شعبے بنائیں', P::roles(['org_owner', 'org_admin', 'principal'])),
            P::perm('organization', 'department', 'update', 'Update departments', 'شعبے ترمیم کریں', P::roles(['org_owner', 'org_admin', 'principal'])),
            P::perm('organization', 'department', 'delete', 'Delete departments', 'شعبے حذف کریں', P::roles(['org_owner', 'org_admin'])),

            P::perm('organization', 'shift', 'view', 'View shifts', 'شفٹیں دیکھیں', P::roles([...$mgt, 'hr_manager', 'academic_coordinator'])),
            P::perm('organization', 'shift', 'create', 'Create shifts', 'شفٹیں بنائیں', P::roles(['org_owner', 'org_admin', 'principal', 'branch_manager'])),
            P::perm('organization', 'shift', 'update', 'Update shifts', 'شفٹیں ترمیم کریں', P::roles(['org_owner', 'org_admin', 'principal', 'branch_manager'])),
            P::perm('organization', 'shift', 'delete', 'Delete shifts', 'شفٹیں حذف کریں', P::roles(['org_owner', 'org_admin', 'principal'])),

            P::perm('organization', 'room', 'view', 'View rooms', 'کمرے دیکھیں', P::roles([...$mgt, 'academic_coordinator', 'exam_controller'])),
            P::perm('organization', 'room', 'create', 'Create rooms', 'کمرے بنائیں', P::roles(['org_admin', 'principal', 'branch_manager'])),
            P::perm('organization', 'room', 'update', 'Update rooms', 'کمرے ترمیم کریں', P::roles(['org_admin', 'principal', 'branch_manager'])),
            P::perm('organization', 'room', 'delete', 'Delete rooms', 'کمرے حذف کریں', P::roles(['org_admin', 'principal'])),

            P::perm('organization', 'onboarding', 'manage', 'Manage onboarding', 'آن بورڈنگ منظم کریں', P::roles(['org_owner', 'org_admin']), orgScopeOnly: true),
        ]);
    }
}
