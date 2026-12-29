<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Academic\Services\ClassNameGenerator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;

final class CreateAcademicClass
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly AcademicCompatibilityValidator $compatibility,
        private readonly ClassNameGenerator $nameGenerator,
    ) {}

    /**
     * @param  array{name?: string|null, name_ur?: string|null, display_order?: int|null}  $data
     */
    public function execute(
        Branch $branch,
        AcademicSession $session,
        EducationLevel $level,
        StudyGroup $group,
        array $data = [],
        ?int $actorUserId = null,
        ?string $reason = null,
        bool $copySubjectsFromTemplate = true,
    ): AcademicClass {
        $organizationId = Tenancy::current()->requireOrganization();
        $userId = $actorUserId ?? Tenancy::current()->userId;

        $this->sessionState->assertCanCreateOrReactivate($session);
        $this->compatibility->assertClassOfferingValid($branch, $session, $level, $group);

        return DB::transaction(function () use (
            $branch,
            $session,
            $level,
            $group,
            $data,
            $userId,
            $organizationId,
            $reason,
            $copySubjectsFromTemplate,
        ): AcademicClass {
            /** @var AcademicClass|null $existing */
            $existing = AcademicClass::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('branch_id', $branch->id)
                ->where('academic_session_id', $session->id)
                ->where('education_level_id', $level->id)
                ->where('study_group_id', $group->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($existing instanceof AcademicClass) {
                if (! $existing->is_active) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.class_exists_inactive',
                        translationKey: 'academic::errors.class_exists_inactive',
                        context: ['name' => $existing->displayName()],
                    );
                }

                throw new DomainRuleViolation(
                    errorCode: 'academic.class_exists',
                    translationKey: 'academic::errors.class_exists',
                    context: ['name' => $existing->displayName()],
                );
            }

            $generated = $this->nameGenerator->generate($level, $group);
            $name = is_string($data['name'] ?? null) && trim($data['name']) !== ''
                ? trim($data['name'])
                : $generated['name'];
            $nameUr = is_string($data['name_ur'] ?? null) && trim($data['name_ur']) !== ''
                ? trim($data['name_ur'])
                : $generated['name_ur'];
            $displayOrder = isset($data['display_order'])
                ? max(0, $data['display_order'])
                : (int) $level->display_order;

            $class = AcademicClass::withoutAuditing(static function () use (
                $branch,
                $session,
                $level,
                $group,
                $name,
                $nameUr,
                $displayOrder,
                $userId,
                $organizationId,
            ): AcademicClass {
                $model = new AcademicClass([
                    'academic_session_id' => $session->id,
                    'education_level_id' => $level->id,
                    'study_group_id' => $group->id,
                    'name' => mb_substr($name, 0, 100),
                    'name_ur' => mb_substr($nameUr, 0, 100),
                    'display_order' => $displayOrder,
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
                $model->organization_id = $organizationId;
                $model->branch_id = (int) $branch->id;
                $model->save();

                return $model;
            });

            $subjectsCopied = 0;
            if ($copySubjectsFromTemplate) {
                $mappings = StudyGroupSubject::query()
                    ->where('study_group_id', $group->id)
                    ->where('education_level_id', $level->id)
                    ->with('subject')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                ClassSubject::withoutAuditing(static function () use (
                    $mappings,
                    $class,
                    $branch,
                    $userId,
                    $organizationId,
                    &$subjectsCopied,
                ): void {
                    foreach ($mappings as $mapping) {
                        $subject = $mapping->subject;
                        // Owner Decision G: skip inactive or deleted subjects.
                        if (! $subject instanceof Subject || $subject->trashed() || ! $subject->is_active) {
                            continue;
                        }

                        $components = is_array($mapping->default_components) && $mapping->default_components !== []
                            ? $mapping->default_components
                            : ($subject->default_components !== []
                                ? $subject->default_components
                                : [['code' => 'TH', 'name' => 'Theory', 'max' => 100]]);

                        $cs = new ClassSubject([
                            'academic_class_id' => $class->id,
                            'subject_id' => $subject->id,
                            'requirement' => $mapping->requirement,
                            'alternative_set' => $mapping->alternative_set,
                            'elective_bucket' => $mapping->elective_bucket,
                            'periods_per_week' => max(1, (int) $mapping->default_periods_per_week),
                            'components' => $components,
                            'qualification' => $mapping->default_qualification,
                            'is_active' => true,
                            'created_by' => $userId,
                            'updated_by' => $userId,
                        ]);
                        $cs->organization_id = $organizationId;
                        $cs->branch_id = (int) $branch->id;
                        $cs->save();
                        $subjectsCopied++;
                    }
                });
            }

            $this->audit->record(new AuditEntry(
                action: 'academic.class.created',
                module: 'academic',
                auditableType: 'academic_class',
                auditableId: (int) $class->id,
                auditableUuid: $class->uuid,
                oldValues: null,
                newValues: [
                    'branch_id' => (int) $class->branch_id,
                    'academic_session_id' => (int) $class->academic_session_id,
                    'education_level_id' => (int) $class->education_level_id,
                    'study_group_id' => (int) $class->study_group_id,
                    'name' => $class->name,
                    'name_ur' => $class->name_ur,
                    'subjects_copied' => $subjectsCopied,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $userId],
            ));

            return $class;
        });
    }
}
