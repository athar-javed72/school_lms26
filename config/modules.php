<?php

declare(strict_types=1);
use Modules\Academic\Providers\AcademicServiceProvider;
use Modules\Accounting\Providers\AccountingServiceProvider;
use Modules\Administration\Providers\AdministrationServiceProvider;
use Modules\Admission\Providers\AdmissionServiceProvider;
use Modules\Approval\Providers\ApprovalServiceProvider;
use Modules\Assessment\Providers\AssessmentServiceProvider;
use Modules\Attendance\Providers\AttendanceServiceProvider;
use Modules\Audit\Providers\AuditServiceProvider;
use Modules\Communication\Providers\CommunicationServiceProvider;
use Modules\Core\Providers\CoreServiceProvider;
use Modules\Discipline\Providers\DisciplineServiceProvider;
use Modules\Document\Providers\DocumentServiceProvider;
use Modules\Examination\Providers\ExaminationServiceProvider;
use Modules\ExternalExam\Providers\ExternalExamServiceProvider;
use Modules\Fee\Providers\FeeServiceProvider;
use Modules\Guardian\Providers\GuardianServiceProvider;
use Modules\Homework\Providers\HomeworkServiceProvider;
use Modules\HR\Providers\HRServiceProvider;
use Modules\Identity\Providers\IdentityServiceProvider;
use Modules\ImportExport\Providers\ImportExportServiceProvider;
use Modules\Inventory\Providers\InventoryServiceProvider;
use Modules\Learning\Providers\LearningServiceProvider;
use Modules\Leave\Providers\LeaveServiceProvider;
use Modules\Library\Providers\LibraryServiceProvider;
use Modules\Notification\Providers\NotificationServiceProvider;
use Modules\Organization\Providers\OrganizationServiceProvider;
use Modules\Payroll\Providers\PayrollServiceProvider;
use Modules\Platform\Providers\PlatformServiceProvider;
use Modules\Reporting\Providers\ReportingServiceProvider;
use Modules\Result\Providers\ResultServiceProvider;
use Modules\Settings\Providers\SettingsServiceProvider;
use Modules\Student\Providers\StudentServiceProvider;
use Modules\Timetable\Providers\TimetableServiceProvider;
use Modules\Transport\Providers\TransportServiceProvider;

return [
    'core' => [
        'folder' => 'Core',
        'code' => 'CORE',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => CoreServiceProvider::class,
        'depends_on' => [],
    ],
    'platform' => [
        'folder' => 'Platform',
        'code' => 'PLT',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => PlatformServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings'],
    ],
    'organization' => [
        'folder' => 'Organization',
        'code' => 'ORG',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => OrganizationServiceProvider::class,
        'depends_on' => ['core'],
    ],
    'identity' => [
        'folder' => 'Identity',
        'code' => 'IAM',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => IdentityServiceProvider::class,
        'depends_on' => ['core', 'organization'],
    ],
    'settings' => [
        'folder' => 'Settings',
        'code' => 'SET',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => SettingsServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity'],
    ],
    'audit' => [
        'folder' => 'Audit',
        'code' => 'AUD',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => AuditServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings'],
    ],
    'notification' => [
        'folder' => 'Notification',
        'code' => 'NTF',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => NotificationServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit'],
    ],
    'approval' => [
        'folder' => 'Approval',
        'code' => 'APR',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => ApprovalServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification'],
    ],
    'import_export' => [
        'folder' => 'ImportExport',
        'code' => 'IMX',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => ImportExportServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit'],
    ],
    'document' => [
        'folder' => 'Document',
        'code' => 'DOC',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => DocumentServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit'],
    ],
    'hr' => [
        'folder' => 'HR',
        'code' => 'HR',
        'tier' => 'standard',
        'release' => 'R1',
        'provider' => HRServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'approval', 'document'],
    ],
    'academic' => [
        'folder' => 'Academic',
        'code' => 'ACD',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => AcademicServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'hr'],
    ],
    'administration' => [
        'folder' => 'Administration',
        'code' => 'ADN',
        'tier' => 'standard',
        'release' => 'R1',
        'provider' => AdministrationServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'document', 'academic'],
    ],
    'student' => [
        'folder' => 'Student',
        'code' => 'STU',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => StudentServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'approval', 'document', 'academic'],
    ],
    'guardian' => [
        'folder' => 'Guardian',
        'code' => 'GRD',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => GuardianServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'student'],
    ],
    'attendance' => [
        'folder' => 'Attendance',
        'code' => 'ATT',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => AttendanceServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'approval', 'hr', 'academic', 'administration', 'student'],
    ],
    'leave' => [
        'folder' => 'Leave',
        'code' => 'LVE',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => LeaveServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'approval', 'hr', 'student', 'attendance'],
    ],
    'accounting' => [
        'folder' => 'Accounting',
        'code' => 'ACC',
        'tier' => 'standard',
        'release' => 'R1',
        'provider' => AccountingServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'approval'],
    ],
    'fee' => [
        'folder' => 'Fee',
        'code' => 'FEE',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => FeeServiceProvider::class,
        'depends_on' => [
            'core', 'organization', 'identity', 'settings', 'audit', 'approval',
            'notification', 'document', 'academic', 'student', 'guardian', 'accounting',
        ],
    ],
    'admission' => [
        'folder' => 'Admission',
        'code' => 'ADM',
        'tier' => 'standard',
        'release' => 'R1',
        'provider' => AdmissionServiceProvider::class,
        'depends_on' => [
            'core', 'organization', 'identity', 'settings', 'audit',
            'notification', 'document', 'academic', 'student', 'guardian', 'fee',
        ],
    ],
    'examination' => [
        'folder' => 'Examination',
        'code' => 'EXM',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => ExaminationServiceProvider::class,
        'depends_on' => [
            'core', 'organization', 'identity', 'settings', 'audit',
            'approval', 'document', 'hr', 'academic', 'student', 'fee',
        ],
    ],
    'result' => [
        'folder' => 'Result',
        'code' => 'RES',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => ResultServiceProvider::class,
        'depends_on' => [
            'core', 'organization', 'identity', 'settings', 'audit',
            'notification', 'approval', 'document', 'academic', 'student', 'attendance', 'examination',
        ],
    ],
    'external_exam' => [
        'folder' => 'ExternalExam',
        'code' => 'EXT',
        'tier' => 'standard',
        'release' => 'R1',
        'provider' => ExternalExamServiceProvider::class,
        'depends_on' => ['core', 'academic', 'student', 'guardian', 'fee', 'examination', 'result', 'document'],
    ],
    'timetable' => [
        'folder' => 'Timetable',
        'code' => 'TTB',
        'tier' => 'standard',
        'release' => 'R1',
        'provider' => TimetableServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'hr', 'academic', 'administration', 'attendance'],
    ],
    'communication' => [
        'folder' => 'Communication',
        'code' => 'COMM',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => CommunicationServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'academic', 'student', 'guardian'],
    ],
    'learning' => [
        'folder' => 'Learning',
        'code' => 'LMS',
        'tier' => 'add_on',
        'release' => 'R2',
        'provider' => LearningServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'academic', 'student'],
    ],
    'homework' => [
        'folder' => 'Homework',
        'code' => 'HWK',
        'tier' => 'add_on',
        'release' => 'R2',
        'provider' => HomeworkServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'academic', 'student'],
    ],
    'assessment' => [
        'folder' => 'Assessment',
        'code' => 'ASM',
        'tier' => 'add_on',
        'release' => 'R2',
        'provider' => AssessmentServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'academic', 'student', 'examination'],
    ],
    'payroll' => [
        'folder' => 'Payroll',
        'code' => 'PAY',
        'tier' => 'add_on',
        'release' => 'R2',
        'provider' => PayrollServiceProvider::class,
        'depends_on' => [
            'core', 'organization', 'identity', 'settings', 'audit',
            'approval', 'document', 'hr', 'attendance', 'leave', 'accounting',
        ],
    ],
    'library' => [
        'folder' => 'Library',
        'code' => 'LIB',
        'tier' => 'add_on',
        'release' => 'R3',
        'provider' => LibraryServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'hr', 'student', 'fee'],
    ],
    'transport' => [
        'folder' => 'Transport',
        'code' => 'TRN',
        'tier' => 'add_on',
        'release' => 'R2',
        'provider' => TransportServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'hr', 'student', 'fee'],
    ],
    'inventory' => [
        'folder' => 'Inventory',
        'code' => 'INV',
        'tier' => 'add_on',
        'release' => 'R3',
        'provider' => InventoryServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'approval', 'hr', 'accounting'],
    ],
    'discipline' => [
        'folder' => 'Discipline',
        'code' => 'DSC',
        'tier' => 'add_on',
        'release' => 'R2',
        'provider' => DisciplineServiceProvider::class,
        'depends_on' => ['core', 'organization', 'identity', 'settings', 'audit', 'notification', 'student'],
    ],
    'reporting' => [
        'folder' => 'Reporting',
        'code' => 'RPT',
        'tier' => 'core',
        'release' => 'R1',
        'provider' => ReportingServiceProvider::class,
        'depends_on' => [
            'core', 'platform', 'organization', 'identity', 'settings', 'audit',
            'notification', 'approval', 'import_export', 'document', 'hr', 'academic',
            'administration', 'student', 'guardian', 'attendance', 'leave', 'accounting',
            'fee', 'admission', 'examination', 'result', 'external_exam', 'timetable',
            'communication', 'learning', 'homework', 'assessment', 'payroll', 'library',
            'transport', 'inventory', 'discipline',
        ],
    ],
];
