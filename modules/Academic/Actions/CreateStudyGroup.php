<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Institution;

final class CreateStudyGroup
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{code: string, name: string, name_ur: string, short_name?: string|null, short_name_ur?: string|null, track: AcademicTrack, is_active?: bool}  $data
     */
    public function execute(Institution $institution, array $data, int $actorUserId, ?string $reason = null): StudyGroup
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $code = strtoupper(trim($data['code']));

        return DB::transaction(function () use ($institution, $data, $code, $actorUserId, $organizationId, $reason): StudyGroup {
            $exists = StudyGroup::query()
                ->withTrashed()
                ->where('institution_id', $institution->id)
                ->where('code', $code)
                ->exists();

            if ($exists) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.study_group_code_exists',
                    translationKey: 'academic::errors.study_group_code_exists',
                    context: ['code' => $code],
                );
            }

            $shortName = isset($data['short_name']) && trim((string) $data['short_name']) !== ''
                ? trim((string) $data['short_name'])
                : null;
            $shortNameUr = isset($data['short_name_ur']) && trim((string) $data['short_name_ur']) !== ''
                ? trim((string) $data['short_name_ur'])
                : null;

            /** @var StudyGroup $group */
            $group = StudyGroup::withoutAuditing(static fn (): StudyGroup => StudyGroup::query()->create([
                'institution_id' => $institution->id,
                'code' => $code,
                'name' => trim($data['name']),
                'name_ur' => trim($data['name_ur']),
                'short_name' => $shortName,
                'short_name_ur' => $shortNameUr,
                'track' => $data['track'],
                'is_system' => false,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]));

            $this->audit->record(new AuditEntry(
                action: 'academic.study_group.created',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: null,
                newValues: [
                    'institution_id' => (int) $group->institution_id,
                    'code' => $group->code,
                    'name' => $group->name,
                    'name_ur' => $group->name_ur,
                    'short_name' => $group->short_name,
                    'short_name_ur' => $group->short_name_ur,
                    'track' => $group->track->value,
                    'is_active' => $group->is_active,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $group;
        });
    }
}
