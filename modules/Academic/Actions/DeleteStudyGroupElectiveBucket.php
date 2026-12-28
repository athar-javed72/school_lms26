<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DeleteStudyGroupElectiveBucket
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(StudyGroup $group, EducationLevel $level, string $bucketCode, int $actorUserId): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($group, $level, $bucketCode, $actorUserId, $organizationId): void {
            /** @var StudyGroupElectiveBucket|null $bucket */
            $bucket = StudyGroupElectiveBucket::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->where('bucket_code', $bucketCode)
                ->lockForUpdate()
                ->first();

            if ($bucket === null) {
                return;
            }

            $inUse = StudyGroupSubject::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->where('elective_bucket', $bucketCode)
                ->exists();

            if ($inUse) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.bucket_in_use',
                    translationKey: 'academic::errors.bucket_in_use',
                    context: ['bucket' => $bucket->displayLabel()],
                );
            }

            $old = [
                'level_code' => $level->code,
                'bucket_code' => $bucket->bucket_code,
                'label' => $bucket->label,
            ];

            StudyGroupElectiveBucket::withoutAuditing(static fn () => $bucket->delete());

            $this->audit->record(new AuditEntry(
                action: 'academic.elective_bucket.deleted',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: $old,
                newValues: null,
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }
}
