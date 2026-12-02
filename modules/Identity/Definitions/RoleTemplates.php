<?php

declare(strict_types=1);

namespace Modules\Identity\Definitions;

use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;

final class RoleTemplates
{
    /**
     * @return list<array{
     *     slug: string,
     *     name_en: string,
     *     name_ur: string,
     *     portal: Portal,
     *     default_scope_type: ScopeType,
     *     default_visibility: VisibilityLevel,
     *     requires_two_factor: bool,
     *     is_locked: bool,
     *     template_version: int
     * }>
     */
    public static function tenant(): array
    {
        return [
            self::template('org_owner', 'Organization Owner', 'تنظیم کا مالک', Portal::App, ScopeType::Organization, VisibilityLevel::Organization, true, true),
            self::template('org_admin', 'Organization Admin', 'تنظیمی منتظم', Portal::App, ScopeType::Organization, VisibilityLevel::Organization, true, false),
            self::template('principal', 'Principal', 'پرنسپل', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, true, false),
            self::template('vice_principal', 'Vice Principal', 'وائس پرنسپل', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('branch_manager', 'Branch Manager', 'برانچ مینیجر', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('hod', 'Head of Department', 'شعبہ سربراہ', Portal::App, ScopeType::Branch, VisibilityLevel::Assigned, false, false),
            self::template('academic_coordinator', 'Academic Coordinator', 'تعلیمی کوآرڈینیٹر', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('class_teacher', 'Class Teacher', 'کلاس ٹیچر', Portal::App, ScopeType::Branch, VisibilityLevel::Assigned, false, false),
            self::template('subject_teacher', 'Subject Teacher', 'مضمون ٹیچر', Portal::App, ScopeType::Branch, VisibilityLevel::Assigned, false, false),
            self::template('accountant', 'Accountant', 'اکاؤنٹنٹ', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, true, false),
            self::template('cashier', 'Cashier', 'کیشیئر', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('hr_manager', 'HR Manager', 'ایچ آر مینیجر', Portal::App, ScopeType::Organization, VisibilityLevel::Branch, true, false),
            self::template('librarian', 'Librarian', 'لائبریرین', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('exam_controller', 'Examination Controller', 'امتحان کنٹرولر', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('admission_officer', 'Admission Officer', 'داخلہ افسر', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('receptionist', 'Receptionist', 'ریسیپشنسٹ', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('transport_manager', 'Transport Manager', 'ٹرانسپورٹ مینیجر', Portal::App, ScopeType::Branch, VisibilityLevel::Branch, false, false),
            self::template('transport_staff', 'Transport Staff', 'ٹرانسپورٹ عملہ', Portal::App, ScopeType::Branch, VisibilityLevel::Assigned, false, false),
            self::template('it_admin', 'IT Administrator', 'آئی ٹی منتظم', Portal::App, ScopeType::Organization, VisibilityLevel::Branch, true, false),
            self::template('support_staff', 'Support Staff', 'معاون عملہ', Portal::App, ScopeType::Branch, VisibilityLevel::Own, false, false),
            self::template('student', 'Student', 'طالب علم', Portal::Student, ScopeType::Branch, VisibilityLevel::Own, false, true),
            self::template('guardian', 'Parent / Guardian', 'والدین / سرپرست', Portal::Guardian, ScopeType::Organization, VisibilityLevel::Own, false, true),
        ];
    }

    /**
     * @return list<array{
     *     slug: string,
     *     name_en: string,
     *     name_ur: string,
     *     portal: Portal,
     *     default_scope_type: ScopeType,
     *     default_visibility: VisibilityLevel,
     *     requires_two_factor: bool,
     *     is_locked: bool,
     *     template_version: int
     * }>
     */
    public static function platform(): array
    {
        return [
            self::template('platform_super_admin', 'Platform Super Admin', 'پلیٹ فارم سپر ایڈمن', Portal::Platform, ScopeType::Organization, VisibilityLevel::Organization, true, false),
            self::template('platform_support', 'Platform Support', 'پلیٹ فارم سپورٹ', Portal::Platform, ScopeType::Organization, VisibilityLevel::Organization, true, false),
            self::template('platform_billing', 'Platform Billing', 'پلیٹ فارم بلنگ', Portal::Platform, ScopeType::Organization, VisibilityLevel::Organization, true, false),
        ];
    }

    /**
     * @return array{
     *     slug: string,
     *     name_en: string,
     *     name_ur: string,
     *     portal: Portal,
     *     default_scope_type: ScopeType,
     *     default_visibility: VisibilityLevel,
     *     requires_two_factor: bool,
     *     is_locked: bool,
     *     template_version: int
     * }
     */
    private static function template(
        string $slug,
        string $nameEn,
        string $nameUr,
        Portal $portal,
        ScopeType $defaultScopeType,
        VisibilityLevel $defaultVisibility,
        bool $requiresTwoFactor,
        bool $isLocked,
    ): array {
        return [
            'slug' => $slug,
            'name_en' => $nameEn,
            'name_ur' => $nameUr,
            'portal' => $portal,
            'default_scope_type' => $defaultScopeType,
            'default_visibility' => $defaultVisibility,
            'requires_two_factor' => $requiresTwoFactor,
            'is_locked' => $isLocked,
            'template_version' => 1,
        ];
    }
}
