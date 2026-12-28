<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions;

use Modules\Core\Support\PermissionDefinitionBuilder as P;

/**
 * Academic permissions for P03.1 per D05 5.7.6.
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
        $subjectWriters = array_merge(
            P::roles(['org_owner', 'org_admin', 'academic_coordinator']),
            ['hod' => 'assigned'],
        );

        return P::merge([
            // academic.session
            P::perm('academic', 'session', 'view', 'View academic sessions', 'تعلیمی سیشن دیکھیں', P::roles(P::STAFF)),
            P::perm('academic', 'session', 'create', 'Create academic sessions', 'تعلیمی سیشن بنائیں', P::roles(['org_owner', 'org_admin', 'principal'])),
            P::perm('academic', 'session', 'update', 'Update academic sessions', 'تعلیمی سیشن میں ترمیم کریں', P::roles(['org_owner', 'org_admin', 'principal'])),
            P::perm('academic', 'session', 'delete', 'Delete planning academic sessions', 'منصوبہ بندی کے تعلیمی سیشن حذف کریں', P::roles(['org_owner'])),
            P::perm('academic', 'session', 'manage', 'Activate and close academic sessions', 'تعلیمی سیشن فعال اور بند کریں', P::roles(['org_owner', 'principal'])),

            // academic.education_level
            P::perm('academic', 'education_level', 'view', 'View education levels and progressions', 'تعلیمی درجات اور ترقی کے راستے دیکھیں', P::roles(P::STAFF)),
            P::perm('academic', 'education_level', 'create', 'Create education levels and progressions', 'تعلیمی درجات اور ترقی کے راستے بنائیں', P::roles(['org_owner', 'org_admin'])),
            P::perm('academic', 'education_level', 'update', 'Update education levels and progressions', 'تعلیمی درجات اور ترقی کے راستوں میں ترمیم کریں', P::roles(['org_owner', 'org_admin'])),
            P::perm('academic', 'education_level', 'delete', 'Deactivate education levels and remove progressions', 'تعلیمی درجات غیر فعال اور راستے حذف کریں', P::roles(['org_owner', 'org_admin'])),

            // academic.study_group
            P::perm('academic', 'study_group', 'view', 'View study groups and elective buckets', 'اسٹڈی گروپس اور اختیاری مجموعے دیکھیں', P::roles(P::STAFF)),
            P::perm('academic', 'study_group', 'create', 'Create study groups and buckets', 'اسٹڈی گروپس اور اختیاری مجموعے بنائیں', P::roles(['org_owner', 'org_admin'])),
            P::perm('academic', 'study_group', 'update', 'Update study groups and mappings', 'اسٹڈی گروپس اور میپنگز میں ترمیم کریں', P::roles(['org_owner', 'org_admin'])),
            P::perm('academic', 'study_group', 'delete', 'Delete study groups and buckets', 'اسٹڈی گروپس اور اختیاری مجموعے حذف کریں', P::roles(['org_owner', 'org_admin'])),

            // academic.subject
            P::perm('academic', 'subject', 'view', 'View subjects', 'مضامین دیکھیں', P::roles(P::STAFF)),
            P::perm('academic', 'subject', 'create', 'Create subjects', 'مضامین بنائیں', $subjectWriters),
            P::perm('academic', 'subject', 'update', 'Update subjects', 'مضامین میں ترمیم کریں', $subjectWriters),
            P::perm('academic', 'subject', 'delete', 'Deactivate subjects', 'مضامین غیر فعال کریں', P::roles(['org_owner', 'org_admin'])),
            P::perm('academic', 'subject', 'import', 'Import subjects', 'مضامین درآمد کریں', P::roles(['org_admin', 'academic_coordinator'])),
            P::perm('academic', 'subject', 'export', 'Export subjects', 'مضامین برآمد کریں', P::roles(['org_admin', 'academic_coordinator'])),
        ]);
    }
}
