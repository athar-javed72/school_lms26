<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DeleteSession
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly AcademicClassUsage $classUsage,
    ) {}

    public function execute(AcademicSession $session, int $actorUserId, ?string $reason = null): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($session, $actorUserId, $organizationId, $reason): void {
            /** @var AcademicSession $locked */
            $locked = AcademicSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== SessionStatus::Planning) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_only_planning_deletable',
                    translationKey: 'academic::errors.session_only_planning_deletable',
                );
            }

            if ($this->classUsage->sessionHasClasses($locked)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_has_classes_cannot_delete',
                    translationKey: 'academic::errors.session_has_classes_cannot_delete',
                );
            }

            $old = [
                'name' => $locked->name,
                'track' => $locked->track->value,
                'status' => $locked->status->value,
                'starts_on' => $locked->starts_on->toDateString(),
                'ends_on' => $locked->ends_on->toDateString(),
            ];

            AcademicSession::withoutAuditing(static fn () => $locked->delete());

            $this->audit->record(new AuditEntry(
                action: 'academic.session.deleted',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: null,
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }
}
