<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class DeleteEducationLevelProgression
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(EducationLevel $fromLevel, EducationLevel $toLevel, int $actorUserId): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($fromLevel, $toLevel, $actorUserId, $organizationId): void {
            /** @var EducationLevelProgression|null $progression */
            $progression = EducationLevelProgression::query()
                ->where('from_level_id', $fromLevel->id)
                ->where('to_level_id', $toLevel->id)
                ->lockForUpdate()
                ->first();

            if ($progression === null) {
                return;
            }

            $old = [
                'from_level_code' => $fromLevel->code,
                'to_level_code' => $toLevel->code,
                'track' => $progression->track->value,
                'is_default' => $progression->is_default,
            ];

            EducationLevelProgression::withoutAuditing(static fn () => $progression->delete());

            $this->audit->record(new AuditEntry(
                action: 'academic.progression.deleted',
                module: 'academic',
                auditableType: 'education_level',
                auditableId: (int) $fromLevel->id,
                auditableUuid: $fromLevel->uuid,
                oldValues: $old,
                newValues: null,
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }
}
