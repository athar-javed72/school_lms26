<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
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
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    CoreServiceProvider::class,
    PlatformServiceProvider::class,
    OrganizationServiceProvider::class,
    IdentityServiceProvider::class,
    SettingsServiceProvider::class,
    AuditServiceProvider::class,
    NotificationServiceProvider::class,
    ApprovalServiceProvider::class,
    ImportExportServiceProvider::class,
    DocumentServiceProvider::class,
    HRServiceProvider::class,
    AcademicServiceProvider::class,
    AdministrationServiceProvider::class,
    StudentServiceProvider::class,
    GuardianServiceProvider::class,
    AttendanceServiceProvider::class,
    LeaveServiceProvider::class,
    AccountingServiceProvider::class,
    FeeServiceProvider::class,
    AdmissionServiceProvider::class,
    ExaminationServiceProvider::class,
    ResultServiceProvider::class,
    ExternalExamServiceProvider::class,
    TimetableServiceProvider::class,
    CommunicationServiceProvider::class,
    LearningServiceProvider::class,
    HomeworkServiceProvider::class,
    AssessmentServiceProvider::class,
    PayrollServiceProvider::class,
    LibraryServiceProvider::class,
    TransportServiceProvider::class,
    InventoryServiceProvider::class,
    DisciplineServiceProvider::class,
    ReportingServiceProvider::class,
];
