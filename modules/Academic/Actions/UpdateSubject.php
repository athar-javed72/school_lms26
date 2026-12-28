<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class UpdateSubject
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SubjectComponentsValidator $componentsValidator,
    ) {}

    /**
     * @param  array{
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
    public function execute(Subject $subject, array $data, int $actorUserId, ?string $reason = null): Subject
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $components = $this->componentsValidator->validate($data['default_components']);

        return DB::transaction(function () use ($subject, $data, $components, $actorUserId, $organizationId, $reason): Subject {
            /** @var Subject $locked */
            $locked = Subject::query()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();

            $old = [
                'name' => $locked->name,
                'name_ur' => $locked->name_ur,
                'type' => $locked->type->value,
                'default_components' => $locked->default_components,
                'is_board_subject' => $locked->is_board_subject,
                'department_id' => $locked->department_id,
                'is_active' => $locked->is_active,
            ];

            Subject::withoutAuditing(static function () use ($locked, $data, $components, $actorUserId): void {
                $locked->fill([
                    'name' => trim($data['name']),
                    'name_ur' => trim($data['name_ur']),
                    'type' => $data['type'],
                    'default_components' => $components,
                    'is_board_subject' => array_key_exists('is_board_subject', $data) ? (bool) $data['is_board_subject'] : $locked->is_board_subject,
                    'department_id' => array_key_exists('department_id', $data) ? $data['department_id'] : $locked->department_id,
                    'color' => array_key_exists('color', $data)
                        ? (is_string($data['color']) && trim($data['color']) !== '' ? strtoupper(trim($data['color'])) : null)
                        : $locked->color,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active,
                    'updated_by' => $actorUserId,
                ])->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.subject.updated',
                module: 'academic',
                auditableType: 'subject',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'name_ur' => $locked->name_ur,
                    'type' => $locked->type->value,
                    'default_components' => $locked->default_components,
                    'is_board_subject' => $locked->is_board_subject,
                    'department_id' => $locked->department_id,
                    'is_active' => $locked->is_active,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
