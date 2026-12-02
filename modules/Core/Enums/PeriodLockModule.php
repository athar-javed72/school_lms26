<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum PeriodLockModule: string
{
    case Attendance = 'attendance';
    case StaffAttendance = 'staff_attendance';
    case Fee = 'fee';
    case Accounting = 'accounting';
    case Examination = 'examination';
    case Payroll = 'payroll';
    case Session = 'session';

    public function label(): string
    {
        return __("core::enums.period_lock_module.{$this->value}");
    }
}
