<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\ClassSubjectRemovalCheckRegistry;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeachingGroup;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class UpdateClassSubjects
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly ClassSubjectRemovalCheckRegistry $removalChecks,
        private readonly SubjectComponentsValidator $componentsValidator,
    ) {}

    /**
     * Add a subject to a class (or update an existing inactive row back to active).
     *
     * @param  array{
     *     requirement: SubjectRequirement,
     *     alternative_set?: string|null,
     *     elective_bucket?: string|null,
     *     periods_per_week: int,
     *     components?: list<array{code: string, name: string, max: int}>|null,
     *     qualification?: TargetQualification|null
     * }  $data
     */
    public function add(
        AcademicClass $class,
        Subject $subject,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): ClassSubject {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($class, $subject, $data, $actorUserId, $organizationId, $reason): ClassSubject {
            /** @var AcademicClass $lockedClass */
            $lockedClass = AcademicClass::query()->whereKey($class->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($lockedClass->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanCreateOrReactivate($session);

            $level = $lockedClass->educationLevel;
            if ($level === null || (int) $subject->institution_id !== (int) $level->institution_id) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.cross_institution_mismatch',
                    translationKey: 'academic::errors.cross_institution_mismatch',
                );
            }

            if (! $subject->is_active || $subject->trashed()) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.subject_inactive',
                    translationKey: 'academic::errors.subject_inactive',
                    context: ['name' => $subject->displayName()],
                );
            }

            $bucket = $this->cleanNullable($data['elective_bucket'] ?? null);
            $this->assertBucketExists($lockedClass, $bucket);

            $rawComponents = $data['components'] ?? null;
            $components = is_array($rawComponents) && $rawComponents !== []
                ? $this->componentsValidator->validate($rawComponents)
                : ($subject->default_components !== []
                    ? $subject->default_components
                    : [['code' => 'TH', 'name' => 'Theory', 'max' => 100]]);

            $existing = ClassSubject::query()
                ->where('academic_class_id', $lockedClass->id)
                ->where('subject_id', $subject->id)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof ClassSubject) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.class_subject_exists',
                    translationKey: 'academic::errors.class_subject_exists',
                    context: ['subject' => $subject->displayName()],
                );
            }

            $periods = max(1, min(60, $data['periods_per_week']));
            $altSet = $this->cleanNullable($data['alternative_set'] ?? null);
            $qualification = $data['qualification'] ?? null;

            $row = ClassSubject::withoutAuditing(static function () use (
                $lockedClass,
                $subject,
                $data,
                $altSet,
                $bucket,
                $periods,
                $components,
                $qualification,
                $actorUserId,
                $organizationId,
            ): ClassSubject {
                $model = new ClassSubject([
                    'academic_class_id' => $lockedClass->id,
                    'subject_id' => $subject->id,
                    'requirement' => $data['requirement'],
                    'alternative_set' => $altSet,
                    'elective_bucket' => $bucket,
                    'periods_per_week' => $periods,
                    'components' => $components,
                    'qualification' => $qualification,
                    'is_active' => true,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]);
                $model->organization_id = $organizationId;
                $model->branch_id = (int) $lockedClass->branch_id;
                $model->save();

                return $model;
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.class_subject.added',
                module: 'academic',
                auditableType: 'class_subject',
                auditableId: (int) $row->id,
                auditableUuid: $lockedClass->uuid,
                oldValues: null,
                newValues: [
                    'academic_class_id' => (int) $lockedClass->id,
                    'subject_code' => $subject->code,
                    'requirement' => $row->requirement->value,
                    'alternative_set' => $row->alternative_set,
                    'elective_bucket' => $row->elective_bucket,
                    'periods_per_week' => $row->periods_per_week,
                    'components' => $row->components,
                    'qualification' => $row->qualification?->value,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $row;
        });
    }

    /**
     * Update an existing class subject row (allowed in planning, active, and closing).
     *
     * @param  array{
     *     requirement?: SubjectRequirement,
     *     alternative_set?: string|null,
     *     elective_bucket?: string|null,
     *     periods_per_week?: int,
     *     components?: list<array{code: string, name: string, max: int}>,
     *     qualification?: TargetQualification|null
     * }  $data
     */
    public function update(
        ClassSubject $classSubject,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): ClassSubject {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($classSubject, $data, $actorUserId, $organizationId, $reason): ClassSubject {
            /** @var ClassSubject $locked */
            $locked = ClassSubject::query()->whereKey($classSubject->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicClass $class */
            $class = AcademicClass::query()->whereKey($locked->academic_class_id)->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($class->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanEdit($session);

            $old = [
                'requirement' => $locked->requirement->value,
                'alternative_set' => $locked->alternative_set,
                'elective_bucket' => $locked->elective_bucket,
                'periods_per_week' => $locked->periods_per_week,
                'components' => $locked->components,
                'qualification' => $locked->qualification?->value,
            ];

            $bucket = array_key_exists('elective_bucket', $data)
                ? $this->cleanNullable($data['elective_bucket'])
                : $locked->elective_bucket;
            $this->assertBucketExists($class, $bucket);

            $components = array_key_exists('components', $data)
                ? $this->componentsValidator->validate($data['components'])
                : $locked->components;

            ClassSubject::withoutAuditing(function () use ($locked, $data, $bucket, $components, $actorUserId): void {
                if (isset($data['requirement'])) {
                    $locked->requirement = $data['requirement'];
                }
                if (array_key_exists('alternative_set', $data)) {
                    $locked->alternative_set = $this->cleanNullable($data['alternative_set']);
                }
                $locked->elective_bucket = $bucket;
                if (isset($data['periods_per_week'])) {
                    $locked->periods_per_week = max(1, min(60, $data['periods_per_week']));
                }
                $locked->components = $components;
                if (array_key_exists('qualification', $data)) {
                    $locked->qualification = $data['qualification'];
                }
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.class_subject.updated',
                module: 'academic',
                auditableType: 'class_subject',
                auditableId: (int) $locked->id,
                auditableUuid: $class->uuid,
                oldValues: $old,
                newValues: [
                    'requirement' => $locked->requirement->value,
                    'alternative_set' => $locked->alternative_set,
                    'elective_bucket' => $locked->elective_bucket,
                    'periods_per_week' => $locked->periods_per_week,
                    'components' => $locked->components,
                    'qualification' => $locked->qualification?->value,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }

    /**
     * Owner Decision G: deletes the row, audited, refused if a registered check objects
     * or an active teaching group uses the subject.
     */
    public function remove(ClassSubject $classSubject, int $actorUserId, ?string $reason = null): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($classSubject, $actorUserId, $organizationId, $reason): void {
            /** @var ClassSubject $locked */
            $locked = ClassSubject::query()->whereKey($classSubject->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicClass $class */
            $class = AcademicClass::query()->whereKey($locked->academic_class_id)->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($class->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanEdit($session);

            $hasTeachingGroup = TeachingGroup::query()
                ->where('academic_class_id', $locked->academic_class_id)
                ->where('subject_id', $locked->subject_id)
                ->where('is_active', true)
                ->exists();

            if ($hasTeachingGroup) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.class_subject_used_by_teaching_group',
                    translationKey: 'academic::errors.class_subject_used_by_teaching_group',
                );
            }

            $reasons = $this->removalChecks->check($locked);
            if ($reasons !== []) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.class_subject_removal_blocked',
                    translationKey: 'academic::errors.class_subject_removal_blocked',
                    context: ['reasons' => implode('; ', array_unique($reasons))],
                );
            }

            $old = [
                'academic_class_id' => (int) $locked->academic_class_id,
                'subject_id' => (int) $locked->subject_id,
                'requirement' => $locked->requirement->value,
                'periods_per_week' => $locked->periods_per_week,
                'components' => $locked->components,
            ];

            $id = (int) $locked->id;
            ClassSubject::withoutAuditing(static fn () => $locked->delete());

            $this->audit->record(new AuditEntry(
                action: 'academic.class_subject.removed',
                module: 'academic',
                auditableType: 'class_subject',
                auditableId: $id,
                auditableUuid: $class->uuid,
                oldValues: $old,
                newValues: null,
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }

    private function assertBucketExists(AcademicClass $class, ?string $bucketCode): void
    {
        if ($bucketCode === null) {
            return;
        }

        $exists = StudyGroupElectiveBucket::query()
            ->where('study_group_id', $class->study_group_id)
            ->where('education_level_id', $class->education_level_id)
            ->where('bucket_code', $bucketCode)
            ->exists();

        if (! $exists) {
            throw new DomainRuleViolation(
                errorCode: 'academic.bucket_not_found',
                translationKey: 'academic::errors.bucket_not_found',
                context: ['bucket' => $bucketCode],
            );
        }
    }

    private function cleanNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
