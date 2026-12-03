<?php

declare(strict_types=1);

return [
    'login_event_type' => [
        'login_succeeded' => 'Login Succeeded',
        'login_failed' => 'Login Failed',
        'logout' => 'Logout',
        'lockout' => 'Account Locked Out',
        'password_reset' => 'Password Reset',
        'password_changed' => 'Password Changed',
        'two_factor_failed' => 'Two-Factor Verification Failed',
        'tenant_mismatch' => 'Tenant Mismatch',
        'impersonation_started' => 'Impersonation Started',
        'impersonation_ended' => 'Impersonation Ended',
    ],
    'numbering_scope_type' => [
        'organization' => 'Organization',
        'institution' => 'Institution',
        'branch' => 'Branch',
    ],
    'numbering_reset_policy' => [
        'never' => 'Never',
        'yearly' => 'Yearly',
        'fiscal_yearly' => 'Fiscal Yearly',
        'monthly' => 'Monthly',
    ],
    'file_scan_status' => [
        'pending' => 'Pending Scan',
        'clean' => 'Clean',
        'infected' => 'Infected',
        'skipped' => 'Skipped',
    ],
    'file_purpose' => [
        'photo' => 'Photo',
        'document' => 'Document',
        'attachment' => 'Attachment',
        'export' => 'Export',
        'import' => 'Import',
        'generated_pdf' => 'Generated PDF',
    ],
    'period_lock_module' => [
        'attendance' => 'Student Attendance',
        'staff_attendance' => 'Staff Attendance',
        'fee' => 'Fee',
        'accounting' => 'Accounting',
        'examination' => 'Examination',
        'payroll' => 'Payroll',
        'session' => 'Academic Session',
    ],
    'period_lock_status' => [
        'locked' => 'Locked',
        'unlocked' => 'Unlocked',
    ],
    'webhook_receipt_status' => [
        'received' => 'Received',
        'processed' => 'Processed',
        'failed' => 'Failed',
        'ignored_duplicate' => 'Ignored Duplicate',
        'rejected' => 'Rejected',
    ],
    'bulk_operation_status' => [
        'pending' => 'Pending',
        'running' => 'Running',
        'completed' => 'Completed',
        'completed_with_errors' => 'Completed with Errors',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ],
    'visibility_level' => [
        'own' => 'Own',
        'assigned' => 'Assigned',
        'branch' => 'Branch',
        'institution' => 'Institution',
        'organization' => 'Organization',
    ],
    'scope_type' => [
        'organization' => 'Organization',
        'institution' => 'Institution',
        'branch' => 'Branch',
    ],
    'portal' => [
        'platform' => 'Platform',
        'app' => 'Staff App',
        'guardian' => 'Guardian',
        'student' => 'Student',
    ],
];
