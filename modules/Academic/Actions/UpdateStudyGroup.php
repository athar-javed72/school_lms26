<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class UpdateStudyGroup
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{name: string, name_ur: string, track: AcademicTrack, is_active?: bool}  $data
     */
    public function execute(StudyGroup $group, array $data, int $actorUserId, ?string $reason = null): StudyGroup
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($group, $data, $actorUserId, $organizationId, $reason): StudyGroup {
            /** @var StudyGroup $locked */
            $locked = StudyGroup::query()->whereKey($group->getKey())->lockForUpdate()->firstOrFail();

            $old = [
                'name' => $locked->name,
                'name_ur' => $locked->name_ur,
                'track' => $locked->track->value,
                'is_active' => $locked->is_active,
            ];

            StudyGroup::withoutAuditing(static function () use ($locked, $data, $actorUserId): void {
                $locked->fill([
                    'name' => trim($data['name']),
                    'name_ur' => trim($data['name_ur']),
                    'track' => $data['track'],
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                    'updated_by' => $actorUserId,
                ])->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.study_group.updated',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'name_ur' => $locked->name_ur,
                    'track' => $locked->track->value,
                    'is_active' => $locked->is_active,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
