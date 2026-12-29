<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\ClassDeactivationCheckRegistry;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Section;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DeactivateSection
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly ClassDeactivationCheckRegistry $deactivationChecks,
    ) {}

    public function execute(Section $section, int $actorUserId, ?string $reason = null): Section
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($section, $actorUserId, $organizationId, $reason): Section {
            /** @var Section $locked */
            $locked = Section::query()->whereKey($section->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($locked->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanEdit($session);

            if (! $locked->is_active) {
                return $locked;
            }

            $reasons = $this->deactivationChecks->checkSection($locked);
            if ($reasons !== []) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.section_deactivation_blocked',
                    translationKey: 'academic::errors.section_deactivation_blocked',
                    context: ['reasons' => implode('; ', array_unique($reasons))],
                );
            }

            Section::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = false;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.section.deactivated',
                module: 'academic',
                auditableType: 'section',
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
