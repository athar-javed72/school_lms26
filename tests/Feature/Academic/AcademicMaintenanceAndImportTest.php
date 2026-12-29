<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Actions\AttachStudyGroupLevel;
use Modules\Academic\Actions\CreateEducationLevel;
use Modules\Academic\Actions\CreateStudyGroup;
use Modules\Academic\Actions\CreateSubject;
use Modules\Academic\Actions\DeactivateEducationLevel;
use Modules\Academic\Actions\DeactivateSubject;
use Modules\Academic\Actions\DeleteEducationLevelProgression;
use Modules\Academic\Actions\DeleteStudyGroup;
use Modules\Academic\Actions\DeleteStudyGroupElectiveBucket;
use Modules\Academic\Actions\DetachStudyGroupLevel;
use Modules\Academic\Actions\RemoveStudyGroupSubject;
use Modules\Academic\Actions\ReorderEducationLevel;
use Modules\Academic\Actions\SaveEducationLevelProgression;
use Modules\Academic\Actions\SaveStudyGroupElectiveBucket;
use Modules\Academic\Actions\SaveStudyGroupSubject;
use Modules\Academic\Actions\UpdateEducationLevel;
use Modules\Academic\Actions\UpdateStudyGroup;
use Modules\Academic\Actions\UpdateSubject;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Contributions\SubjectsImportDefinition;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

it('manages education levels, blocks deactivation when in use, and manages cross-institution progressions', function (): void {
    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($actor, $org): void {
        $school = Institution::factory()->create(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);
        $college = Institution::factory()->create(['type' => InstitutionType::College, 'curriculum' => InstitutionCurriculum::National]);

        $c10 = app(CreateEducationLevel::class)->execute($school, [
            'code' => 'C10',
            'name' => 'Class 10',
            'name_ur' => 'جماعت دہم',
            'display_order' => 1,
            'stage' => EducationStage::Secondary,
            'track' => AcademicTrack::National,
            'is_external_exam_level' => true,
        ], $actor->id);

        $i1 = app(CreateEducationLevel::class)->execute($college, [
            'code' => 'I1',
            'name' => 'Inter Part 1',
            'name_ur' => 'انٹر حصہ اول',
            'display_order' => 1,
            'stage' => EducationStage::HigherSecondary,
            'track' => AcademicTrack::National,
            'is_external_exam_level' => true,
        ], $actor->id);

        // Duplicate code rejected
        expect(fn () => app(CreateEducationLevel::class)->execute($school, [
            'code' => 'c10',
            'name' => 'Dup',
            'name_ur' => 'ڈپ',
            'display_order' => 2,
            'stage' => EducationStage::Secondary,
            'track' => AcademicTrack::National,
        ], $actor->id))->toThrow(DomainRuleViolation::class);

        // Reorder
        $c9 = app(CreateEducationLevel::class)->execute($school, [
            'code' => 'C9',
            'name' => 'Class 9',
            'name_ur' => 'جماعت نہم',
            'display_order' => 2,
            'stage' => EducationStage::Secondary,
            'track' => AcademicTrack::National,
        ], $actor->id);
        app(ReorderEducationLevel::class)->execute($c9, 'up', $actor->id);
        expect($c9->fresh()->display_order)->toBe(1)
            ->and($c10->fresh()->display_order)->toBe(2);

        // Fake class usage blocks deactivation (BR-ACD-02)
        app()->instance(AcademicClassUsage::class, new class($c10->id) implements AcademicClassUsage
        {
            public function __construct(private readonly int $busyLevelId) {}

            public function sessionHasClasses(AcademicSession $session): bool
            {
                return false;
            }

            public function levelUsedByActiveSession(EducationLevel $level): bool
            {
                return $level->id === $this->busyLevelId;
            }
        });

        expect(fn () => app(DeactivateEducationLevel::class)->execute($c10, $actor->id))
            ->toThrow(DomainRuleViolation::class);
        expect(fn () => app(UpdateEducationLevel::class)->execute($c10, [
            'name' => 'Class 10',
            'name_ur' => 'جماعت دہم',
            'display_order' => 2,
            'stage' => EducationStage::Secondary,
            'track' => AcademicTrack::National,
            'is_active' => false,
        ], $actor->id))->toThrow(DomainRuleViolation::class);

        // Unused level deactivates cleanly
        app(DeactivateEducationLevel::class)->execute($c9, $actor->id);
        expect($c9->fresh()->is_active)->toBeFalse();

        // Cross-institution progression allowed (DEC-52)
        $p1 = app(SaveEducationLevelProgression::class)->execute($c10, $i1, AcademicTrack::National, true, $actor->id);
        expect($p1->is_default)->toBeTrue();

        // Replacing default demotes previous default
        app(SaveEducationLevelProgression::class)->execute($c10, $c9, AcademicTrack::National, true, $actor->id);
        expect(EducationLevelProgression::query()->where('from_level_id', $c10->id)->where('to_level_id', $i1->id)->value('is_default'))->toBeFalse();
        expect(EducationLevelProgression::query()->where('from_level_id', $c10->id)->where('to_level_id', $c9->id)->value('is_default'))->toBeTrue();

        // Same-level progression rejected by action and DB ck_elp_diff
        expect(fn () => app(SaveEducationLevelProgression::class)->execute($c10, $c10, AcademicTrack::National, false, $actor->id))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => DB::table('education_level_progressions')->insert([
            'organization_id' => $org->id,
            'from_level_id' => $c10->id,
            'to_level_id' => $c10->id,
            'track' => 'national',
            'is_default' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]))->toThrow(QueryException::class);

        app(DeleteEducationLevelProgression::class)->execute($c10, $c9, $actor->id);
        expect(EducationLevelProgression::query()->where('from_level_id', $c10->id)->where('to_level_id', $c9->id)->exists())->toBeFalse();
    });
});

it('manages study groups, protects GEN, validates elective buckets, and maps subjects', function (): void {
    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($actor, $org): void {
        $institution = Institution::factory()->create();
        $level = EducationLevel::factory()->create(['institution_id' => $institution->id, 'code' => 'C9']);
        $subject = app(CreateSubject::class)->execute($institution, [
            'code' => 'PHY',
            'name' => 'Physics',
            'name_ur' => 'طبیعیات',
            'type' => SubjectType::TheoryPractical,
            'default_components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 75], ['code' => 'PR', 'name' => 'Practical', 'max' => 25]],
            'is_board_subject' => true,
        ], $actor->id);

        $gen = StudyGroup::factory()->create([
            'institution_id' => $institution->id,
            'code' => 'GEN',
            'is_system' => true,
        ]);
        expect(fn () => app(DeleteStudyGroup::class)->execute($gen, $actor->id))
            ->toThrow(DomainRuleViolation::class);

        $group = app(CreateStudyGroup::class)->execute($institution, [
            'code' => 'SCI',
            'name' => 'Science',
            'name_ur' => 'سائنس',
            'track' => AcademicTrack::National,
        ], $actor->id);

        $group = app(UpdateStudyGroup::class)->execute($group, [
            'name' => 'Science Group',
            'name_ur' => 'سائنس گروپ',
            'track' => AcademicTrack::National,
            'is_active' => true,
        ], $actor->id);
        expect($group->name)->toBe('Science Group');

        app(AttachStudyGroupLevel::class)->execute($group, $level, $actor->id);

        // Invalid bucket min > max rejected
        expect(fn () => app(SaveStudyGroupElectiveBucket::class)->execute($group, $level, [
            'bucket_code' => 'bad',
            'label' => 'Bad',
            'min_choices' => 3,
            'max_choices' => 1,
        ], $actor->id))->toThrow(DomainRuleViolation::class);

        expect(static fn () => DB::table('study_group_elective_buckets')->insert([
            'organization_id' => $org->id,
            'study_group_id' => $group->id,
            'education_level_id' => $level->id,
            'bucket_code' => 'ck_bad',
            'label' => 'Bad',
            'min_choices' => 2,
            'max_choices' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]))->toThrow(QueryException::class);

        $bucket = app(SaveStudyGroupElectiveBucket::class)->execute($group, $level, [
            'bucket_code' => 'block_a',
            'label' => 'Option Block A',
            'label_ur' => 'آپشن بلاک اے',
            'min_choices' => 1,
            'max_choices' => 1,
            'timetable_block_label' => 'Block A',
        ], $actor->id);

        // Missing bucket reference rejected
        expect(fn () => app(SaveStudyGroupSubject::class)->execute($group, $level, $subject, [
            'requirement' => SubjectRequirement::Elective,
            'elective_bucket' => 'nonexistent',
            'default_periods_per_week' => 5,
        ], $actor->id))->toThrow(DomainRuleViolation::class);

        // Map subject into bucket
        app(SaveStudyGroupSubject::class)->execute($group, $level, $subject, [
            'requirement' => SubjectRequirement::Elective,
            'elective_bucket' => $bucket->bucket_code,
            'default_periods_per_week' => 5,
            'default_components' => [['code' => 'P1', 'name' => 'Paper 1', 'max' => 50], ['code' => 'P2', 'name' => 'Paper 2', 'max' => 50]],
            'default_qualification' => TargetQualification::ALevel,
        ], $actor->id);

        // Cannot delete bucket or detach level while mapping exists
        expect(fn () => app(DeleteStudyGroupElectiveBucket::class)->execute($group, $level, 'block_a', $actor->id))
            ->toThrow(DomainRuleViolation::class);
        expect(fn () => app(DetachStudyGroupLevel::class)->execute($group, $level, $actor->id))
            ->toThrow(DomainRuleViolation::class);

        // Remove mapping, then bucket, then detach level, then delete group
        app(RemoveStudyGroupSubject::class)->execute($group, $level, $subject, $actor->id);
        app(DeleteStudyGroupElectiveBucket::class)->execute($group, $level, 'block_a', $actor->id);
        app(DetachStudyGroupLevel::class)->execute($group, $level, $actor->id);
        app(DeleteStudyGroup::class)->execute($group, $actor->id);
        expect(StudyGroup::query()->whereKey($group->id)->exists())->toBeFalse();

        // Subject update & deactivate
        $subject = app(UpdateSubject::class)->execute($subject, [
            'name' => 'Applied Physics',
            'name_ur' => 'اطلاقی طبیعیات',
            'type' => SubjectType::TheoryPractical,
            'default_components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 70], ['code' => 'PR', 'name' => 'Practical', 'max' => 30]],
            'is_board_subject' => true,
        ], $actor->id);
        expect($subject->name)->toBe('Applied Physics');
        app(DeactivateSubject::class)->execute($subject, $actor->id);
        expect($subject->fresh()->is_active)->toBeFalse();
    });
});

it('validates subject components and imports subjects with update mode by code', function (): void {
    $validator = app(SubjectComponentsValidator::class);
    expect($validator->parseInput('TH:75,PR:25'))->toBe([
        ['code' => 'TH', 'name' => 'Theory', 'max' => 75],
        ['code' => 'PR', 'name' => 'Practical', 'max' => 25],
    ]);
    expect(static fn () => $validator->validate([['code' => 'TH', 'name' => 'A', 'max' => 50], ['code' => 'TH', 'name' => 'B', 'max' => 50]]))
        ->toThrow(DomainRuleViolation::class);
    expect(static fn () => $validator->validate([['code' => 'TH', 'name' => 'Theory', 'max' => 0]]))
        ->toThrow(DomainRuleViolation::class);

    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($org, $actor): void {
        $institution = Institution::factory()->create(['name' => 'Lahore Campus']);
        $existing = Subject::factory()->create([
            'institution_id' => $institution->id,
            'code' => 'PHY',
            'name' => 'Old Physics',
            'name_ur' => 'پرانی طبیعیات',
            'type' => SubjectType::Theory,
            'default_components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 100]],
        ]);

        /** @var SubjectsImportDefinition $definition */
        $definition = app(SubjectsImportDefinition::class);
        expect($definition->supportsUpdateMode())->toBeTrue();

        $contextCreate = new ImportContext(
            organizationId: $org->id,
            branchId: null,
            userId: $actor->id,
            importJobId: 1,
            importJobUuid: '01JTESTIMPORT0000000000001',
            dateFormat: 'Y-m-d',
            duplicateMode: 'skip',
            updateExisting: false,
            locale: 'en',
        );

        // Without update mode, duplicate code is reported as error
        $dup = $definition->findDuplicate(['code' => 'PHY', 'institution_name' => 'Lahore Campus'], $contextCreate);
        expect($dup)->not->toBeNull();

        // Urdu validation message contains no English sentence
        $contextUr = new ImportContext(
            organizationId: $org->id,
            branchId: null,
            userId: $actor->id,
            importJobId: 2,
            importJobUuid: '01JTESTIMPORT0000000000002',
            dateFormat: 'Y-m-d',
            duplicateMode: 'skip',
            updateExisting: true,
            locale: 'ur',
        );
        $badRes = $definition->validateRow(['code' => 'BAD CODE!', 'name' => 'X', 'name_ur' => 'ا', 'type' => 'theory'], $contextUr);
        expect($badRes->errors)->not->toBeEmpty()
            ->and($badRes->errors[0]['message'])->toContain('درست نہیں');

        // With updateExisting = true, updates PHY and creates NEW CHEM
        $refUpdate = $definition->commitRow([
            'institution_name' => 'Lahore Campus',
            'code' => 'PHY',
            'name' => 'Physics Updated',
            'name_ur' => 'طبیعیات جدید',
            'type' => 'theory_practical',
            'components' => 'TH:75,PR:25',
            'is_board_subject' => 'yes',
            'is_active' => 'yes',
        ], $contextUr);
        expect($refUpdate->id)->toBe($existing->id);
        expect($existing->fresh()->name)->toBe('Physics Updated')
            ->and($existing->fresh()->name_ur)->toBe('طبیعیات جدید')
            ->and($existing->fresh()->default_components)->toEqual([
                ['code' => 'TH', 'name' => 'Theory', 'max' => 75],
                ['code' => 'PR', 'name' => 'Practical', 'max' => 25],
            ]);

        $refNew = $definition->commitRow([
            'institution_name' => '',
            'code' => 'CHE',
            'name' => 'Chemistry',
            'name_ur' => 'کیمیا',
            'type' => 'theory_practical',
            'components' => 'TH:75,PR:25',
            'is_board_subject' => 'yes',
            'is_active' => 'yes',
        ], $contextUr);
        expect(Subject::query()->whereKey($refNew->id)->value('code'))->toBe('CHE');
    });
});

it('rejects malformed subject component inputs and formats compact strings', function (): void {
    $validator = app(SubjectComponentsValidator::class);

    expect($validator->parseInput('[{"code":"p1","name":"Paper 1","max":50},{"code":"p2","name":"Paper 2","max":50}]'))->toBe([
        ['code' => 'P1', 'name' => 'Paper 1', 'max' => 50],
        ['code' => 'P2', 'name' => 'Paper 2', 'max' => 50],
    ]);
    expect($validator->parseInput('AS:40:AS Papers,A2:60'))->toBe([
        ['code' => 'AS', 'name' => 'AS Papers', 'max' => 40],
        ['code' => 'A2', 'name' => 'A2 Papers', 'max' => 60],
    ]);
    expect($validator->formatCompact([
        ['code' => 'TH', 'name' => 'Theory', 'max' => 75],
        ['code' => 'PR', 'name' => 'Practical', 'max' => 25],
    ]))->toBe('TH 75, PR 25');
    expect($validator->parseInput('P3:25,P4:25,CUSTOM:50'))->toHaveCount(3);

    foreach (['', '[broken-json', 'TH_ONLY', 'TH:'] as $badInput) {
        expect(static fn () => $validator->parseInput($badInput))->toThrow(DomainRuleViolation::class);
    }

    foreach ([null, [], ['not-an-array'], [['code' => '', 'name' => 'Theory', 'max' => 100]], [['code' => 'TH', 'name' => 'Theory', 'max' => 12.5]]] as $badArray) {
        expect(static fn () => $validator->validate($badArray))->toThrow(DomainRuleViolation::class);
    }

    expect(SubjectRequirement::Compulsory->label())->not->toBe('')
        ->and(SubjectRequirement::Elective->label())->not->toBe('')
        ->and(TargetQualification::AsOnly->label())->not->toBe('')
        ->and(TargetQualification::ALevel->label())->not->toBe('');
});

it('exposes subject import metadata and validates institution, type, components, and department rows', function (): void {
    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($org, $actor): void {
        $instA = Institution::factory()->create(['name' => 'Alpha School', 'name_ur' => 'الفا اسکول']);
        $instB = Institution::factory()->create(['name' => 'Beta College']);
        $dept = Department::factory()->create(['name' => 'Science', 'name_ur' => 'شعبہ سائنس']);
        $trashed = Subject::factory()->create([
            'institution_id' => $instA->id,
            'code' => 'BIO',
            'name' => 'Old Biology',
            'name_ur' => 'پرانی حیاتیات',
            'type' => SubjectType::Theory,
            'default_components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 100]],
        ]);
        $trashed->delete();

        /** @var SubjectsImportDefinition $definition */
        $definition = app(SubjectsImportDefinition::class);
        expect($definition->key())->toBe('subjects')
            ->and($definition->permission())->toBe('academic.subject.import')
            ->and($definition->labelKey())->toBe('academic::screens.imports.subjects.label')
            ->and($definition->descriptionKey())->toBe('academic::screens.imports.subjects.description')
            ->and($definition->columns())->toHaveCount(9)
            ->and($definition->uniquenessKeys())->toBe([['institution_name', 'code']]);

        $ctx = new ImportContext(
            organizationId: $org->id,
            branchId: null,
            userId: $actor->id,
            importJobId: 3,
            importJobUuid: '01JTESTIMPORT0000000000003',
            dateFormat: 'Y-m-d',
            duplicateMode: 'skip',
            updateExisting: true,
            locale: 'en',
        );

        // Missing institution when multiple active institutions exist, plus invalid type, components, and department
        $invalid = $definition->validateRow([
            'institution_name' => '',
            'code' => 'CSC',
            'name' => 'Computer',
            'name_ur' => 'کمپیوٹر',
            'type' => 'unknown_type',
            'components' => 'BADFORMAT',
            'department_name' => 'Missing Dept',
            'is_board_subject' => true,
            'is_active' => '',
        ], $ctx);
        $errorColumns = array_column($invalid->errors, 'column');
        expect($errorColumns)->toContain('institution_name', 'type', 'components', 'department_name');

        // Valid row with department and default components for practical type
        $valid = $definition->validateRow([
            'institution_name' => 'Alpha School',
            'code' => 'LAB',
            'name' => 'Science Lab',
            'name_ur' => 'سائنس لیب',
            'type' => 'practical',
            'department_name' => 'Science',
            'is_board_subject' => 'no',
            'is_active' => 'yes',
        ], $ctx);
        expect($valid->errors)->toBeEmpty()
            ->and($valid->displayData['department_name'])->toBe('Science');

        // Duplicate checks return null for blank code, unknown institution, and new code
        expect($definition->findDuplicate(['code' => '', 'institution_name' => 'Alpha School'], $ctx))->toBeNull()
            ->and($definition->findDuplicate(['code' => 'LAB', 'institution_name' => 'Unknown'], $ctx))->toBeNull()
            ->and($definition->findDuplicate(['code' => 'LAB', 'institution_name' => 'Alpha School'], $ctx))->toBeNull();

        // Committing without a resolvable institution throws
        expect(static fn () => $definition->commitRow([
            'institution_name' => '',
            'code' => 'LAB',
            'name' => 'Science Lab',
            'name_ur' => 'سائنس لیب',
            'type' => 'practical',
        ], $ctx))->toThrow(DomainRuleViolation::class);

        // Committing a soft-deleted code in update mode restores and updates it with department
        $ref = $definition->commitRow([
            'institution_name' => 'Alpha School',
            'code' => 'BIO',
            'name' => 'Biology Restored',
            'name_ur' => 'حیاتیات بحال',
            'type' => 'practical',
            'components' => '',
            'department_name' => 'Science',
            'is_board_subject' => 'yes',
            'is_active' => 'yes',
        ], $ctx);
        expect($ref->id)->toBe($trashed->id);
        $restored = Subject::query()->whereKey($trashed->id)->firstOrFail();
        expect($restored->trashed())->toBeFalse()
            ->and($restored->department_id)->toBe($dept->id)
            ->and($restored->default_components)->toEqual([['code' => 'PR', 'name' => 'Practical', 'max' => 100]]);
    });
});
