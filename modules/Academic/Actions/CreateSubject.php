<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Institution;

final class CreateSubject
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SubjectComponentsValidator $componentsValidator,
    ) {}

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     type: SubjectType,
     *     default_components: mixed,
     *     is_board_subject?: bool,
     *     department_id?: int|null,
     *     color?: string|null,
     *     is_active?: bool
     * }  $data
     */
    public function execute(Institution $institution, array $data, int $actorUserId, ?string $reason = null): Subject
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $code = strtoupper(trim($data['code']));
        $components = $this->componentsValidator->validate($data['default_components']);

        return DB::transaction(function () use ($institution, $data, $code, $components, $actorUserId, $organizationId, $reason): Subject {
            $exists = Subject::query()
                ->withTrashed()
                ->where('institution_id', $institution->id)
                ->where('code', $code)
                ->exists();

            if ($exists) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.subject_code_exists',
                    translationKey: 'academic::errors.subject_code_exists',
                    context: ['code' => $code],
                );
            }

            /** @var Subject $subject */
            $subject = Subject::withoutAuditing(static fn (): Subject => Subject::query()->create([
                'institution_id' => $institution->id,
                'code' => $code,
                'name' => trim($data['name']),
                'name_ur' => trim($data['name_ur']),
                'type' => $data['type'],
                'default_components' => $components,
                'is_board_subject' => (bool) ($data['is_board_subject'] ?? false),
                'department_id' => $data['department_id'] ?? null,
                'color' => isset($data['color']) && $data['color'] !== '' ? strtoupper(trim($data['color'])) : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]));

            $this->audit->record(new AuditEntry(
                action: 'academic.subject.created',
                module: 'academic',
                auditableType: 'subject',
                auditableId: (int) $subject->id,
                auditableUuid: $subject->uuid,
                oldValues: null,
                newValues: [
                    'institution_id' => (int) $subject->institution_id,
                    'code' => $subject->code,
                    'name' => $subject->name,
                    'name_ur' => $subject->name_ur,
                    'type' => $subject->type->value,
                    'default_components' => $subject->default_components,
                    'is_board_subject' => $subject->is_board_subject,
                    'department_id' => $subject->department_id,
                    'is_active' => $subject->is_active,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $subject;
        });
    }
}
