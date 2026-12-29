<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DetachStudyGroupLevel
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(StudyGroup $group, EducationLevel $level, int $actorUserId): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($group, $level, $actorUserId, $organizationId): void {
            // Owner Decision H: refused while a class in a planning, active, or closing session uses this pair.
            $inOpenSession = Tenancy::bypass(
                static fn (): bool => AcademicClass::query()
                    ->where('organization_id', $organizationId)
                    ->where('study_group_id', $group->id)
                    ->where('education_level_id', $level->id)
                    ->whereHas('academicSession', static function ($query): void {
                        $query->whereIn('status', [
                            SessionStatus::Planning->value,
                            SessionStatus::Active->value,
                            SessionStatus::Closing->value,
                        ]);
                    })
                    ->exists(),
                'Check whether group-level pair is referenced by an open session class (DEC-348).',
            );

            if ($inOpenSession) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.group_level_in_use',
                    translationKey: 'academic::errors.group_level_in_use',
                );
            }

            $hasSubjects = StudyGroupSubject::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->exists();
            $hasBuckets = StudyGroupElectiveBucket::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->exists();

            if ($hasSubjects || $hasBuckets) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.group_level_has_mappings',
                    translationKey: 'academic::errors.group_level_has_mappings',
                );
            }

            $row = StudyGroupLevel::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->first();

            if ($row === null) {
                return;
            }

            StudyGroupLevel::withoutAuditing(static fn () => $row->delete());

            $this->audit->record(new AuditEntry(
                action: 'academic.study_group_level.detached',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: ['level_code' => $level->code, 'group_code' => $group->code],
                newValues: null,
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }
}
