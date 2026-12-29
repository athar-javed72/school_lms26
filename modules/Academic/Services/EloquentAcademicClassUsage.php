<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Tenancy\Tenancy;

/**
 * Owner Decision H: real usage checks against academic_classes (replaces NullAcademicClassUsage).
 * Runs across all branches of the organization because sessions and levels are institution-wide.
 */
final class EloquentAcademicClassUsage implements AcademicClassUsage
{
    public function sessionHasClasses(AcademicSession $session): bool
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return Tenancy::bypass(
            static fn (): bool => AcademicClass::query()
                ->where('organization_id', $organizationId)
                ->where('academic_session_id', $session->id)
                ->where('is_active', true)
                ->exists(),
            'Check whether academic session has any active class across branches (DEC-348).',
        );
    }

    public function levelUsedByActiveSession(EducationLevel $level): bool
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return Tenancy::bypass(
            static fn (): bool => AcademicClass::query()
                ->where('organization_id', $organizationId)
                ->where('education_level_id', $level->id)
                ->where('is_active', true)
                ->whereHas('academicSession', static function ($query): void {
                    $query->where('status', SessionStatus::Active->value);
                })
                ->exists(),
            'Check whether education level is used by active-session classes across branches (DEC-348).',
        );
    }
}
