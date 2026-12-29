<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\ClassDeactivationCheckRegistry;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeachingGroup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DeactivateAcademicClass
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly ClassDeactivationCheckRegistry $deactivationChecks,
    ) {}

    public function execute(AcademicClass $class, int $actorUserId, ?string $reason = null): AcademicClass
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($class, $actorUserId, $organizationId, $reason): AcademicClass {
            /** @var AcademicClass $locked */
            $locked = AcademicClass::query()->whereKey($class->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($locked->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanEdit($session);

            if (! $locked->is_active) {
                return $locked;
            }

            $reasons = $this->deactivationChecks->checkClass($locked);
            $activeSections = Section::query()
                ->where('academic_class_id', $locked->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();

            foreach ($activeSections as $section) {
                foreach ($this->deactivationChecks->checkSection($section) as $secReason) {
                    $reasons[] = $secReason;
                }
            }

            if ($reasons !== []) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.class_deactivation_blocked',
                    translationKey: 'academic::errors.class_deactivation_blocked',
                    context: ['reasons' => implode('; ', array_unique($reasons))],
                );
            }

            $sectionsDeactivated = 0;
            Section::withoutAuditing(static function () use ($activeSections, $actorUserId, &$sectionsDeactivated): void {
                foreach ($activeSections as $section) {
                    $section->is_active = false;
                    $section->updated_by = $actorUserId;
                    $section->save();
                    $sectionsDeactivated++;
                }
            });

            $groupsDeactivated = 0;
            $activeGroups = TeachingGroup::query()
                ->where('academic_class_id', $locked->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();
            TeachingGroup::withoutAuditing(static function () use ($activeGroups, $actorUserId, &$groupsDeactivated): void {
                foreach ($activeGroups as $group) {
                    $group->is_active = false;
                    $group->updated_by = $actorUserId;
                    $group->save();
                    $groupsDeactivated++;
                }
            });

            AcademicClass::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = false;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.class.deactivated',
                module: 'academic',
                auditableType: 'academic_class',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['is_active' => true],
                newValues: [
                    'is_active' => false,
                    'sections_deactivated' => $sectionsDeactivated,
                    'teaching_groups_deactivated' => $groupsDeactivated,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
