<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DeactivateEducationLevel
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly AcademicClassUsage $classUsage,
    ) {}

    public function execute(EducationLevel $level, int $actorUserId, ?string $reason = null): EducationLevel
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($level, $actorUserId, $organizationId, $reason): EducationLevel {
            /** @var EducationLevel $locked */
            $locked = EducationLevel::query()->whereKey($level->getKey())->lockForUpdate()->firstOrFail();

            if ($this->classUsage->levelUsedByActiveSession($locked)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.level_in_use',
                    translationKey: 'academic::errors.level_in_use',
                    context: ['code' => $locked->code],
                );
            }

            if (! $locked->is_active) {
                return $locked;
            }

            EducationLevel::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = false;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.education_level.deactivated',
                module: 'academic',
                auditableType: 'education_level',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['is_active' => true],
                newValues: ['is_active' => false],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
