<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\Subject;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class DeactivateSubject
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(Subject $subject, int $actorUserId, ?string $reason = null): Subject
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($subject, $actorUserId, $organizationId, $reason): Subject {
            /** @var Subject $locked */
            $locked = Subject::query()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                return $locked;
            }

            Subject::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = false;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.subject.deactivated',
                module: 'academic',
                auditableType: 'subject',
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
