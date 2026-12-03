<?php

declare(strict_types=1);

return [
    'login_event_type' => [
        'login_succeeded' => 'لاگ ان کامیاب',
        'login_failed' => 'لاگ ان ناکام',
        'logout' => 'لاگ آؤٹ',
        'lockout' => 'اکاؤنٹ عارضی طور پر بند',
        'password_reset' => 'پاس ورڈ ری سیٹ',
        'password_changed' => 'پاس ورڈ تبدیل ہوا',
        'two_factor_failed' => 'دو مرحلہ تصدیق ناکام',
        'tenant_mismatch' => 'ٹیننٹ عدم مطابقت',
        'impersonation_started' => 'سپورٹ رسائی شروع',
        'impersonation_ended' => 'سپورٹ رسائی ختم',
    ],
    'numbering_scope_type' => [
        'organization' => 'تنظیم',
        'institution' => 'ادارہ',
        'branch' => 'برانچ',
    ],
    'numbering_reset_policy' => [
        'never' => 'کبھی نہیں',
        'yearly' => 'سالانہ',
        'fiscal_yearly' => 'مالی سالانہ',
        'monthly' => 'ماہانہ',
    ],
    'file_scan_status' => [
        'pending' => 'اسکین زیر التواء',
        'clean' => 'محفوظ',
        'infected' => 'متاثرہ',
        'skipped' => 'نظرانداز',
    ],
    'file_purpose' => [
        'photo' => 'تصویر',
        'document' => 'دستاویز',
        'attachment' => 'منسلکہ',
        'export' => 'ایکسپورٹ',
        'import' => 'امپورٹ',
        'generated_pdf' => 'تیار شدہ پی ڈی ایف',
    ],
    'period_lock_module' => [
        'attendance' => 'طلبہ حاضری',
        'staff_attendance' => 'عملہ حاضری',
        'fee' => 'فیس',
        'accounting' => 'اکاؤنٹنگ',
        'examination' => 'امتحانات',
        'payroll' => 'پے رول',
        'session' => 'تعلیمی سیشن',
    ],
    'period_lock_status' => [
        'locked' => 'مقفل',
        'unlocked' => 'کھلا',
    ],
    'webhook_receipt_status' => [
        'received' => 'موصول',
        'processed' => 'مکمل',
        'failed' => 'ناکام',
        'ignored_duplicate' => 'نقل نظرانداز',
        'rejected' => 'مسترد',
    ],
    'bulk_operation_status' => [
        'pending' => 'زیر التواء',
        'running' => 'جاری',
        'completed' => 'مکمل',
        'completed_with_errors' => 'غلطیوں کے ساتھ مکمل',
        'failed' => 'ناکام',
        'cancelled' => 'منسوخ',
    ],
    'visibility_level' => [
        'own' => 'ذاتی',
        'assigned' => 'تفویض کردہ',
        'branch' => 'برانچ',
        'institution' => 'ادارہ',
        'organization' => 'تنظیم',
    ],
    'scope_type' => [
        'organization' => 'تنظیم',
        'institution' => 'ادارہ',
        'branch' => 'برانچ',
    ],
    'portal' => [
        'platform' => 'پلیٹ فارم',
        'app' => 'عملہ پورٹل',
        'guardian' => 'سرپرست',
        'student' => 'طالب علم',
    ],
];
