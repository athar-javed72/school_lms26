<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Actions\ApplyAcademicTemplate;
use Modules\Academic\Actions\CreateAcademicClass;
use Modules\Academic\Actions\CreateSection;
use Modules\Academic\Actions\CreateTeachingGroup;
use Modules\Academic\Actions\DeactivateAcademicClass;
use Modules\Academic\Actions\DeactivateEducationLevel;
use Modules\Academic\Actions\DeactivateSection;
use Modules\Academic\Actions\DeactivateTeachingGroup;
use Modules\Academic\Actions\DeleteStudyGroup;
use Modules\Academic\Actions\DetachStudyGroupLevel;
use Modules\Academic\Actions\ReactivateAcademicClass;
use Modules\Academic\Actions\ReactivateSection;
use Modules\Academic\Actions\ReactivateTeachingGroup;
use Modules\Academic\Actions\UpdateAcademicClass;
use Modules\Academic\Actions\UpdateClassSubjects;
use Modules\Academic\Actions\UpdateSection;
use Modules\Academic\Actions\UpdateStudyGroup;
use Modules\Academic\Actions\UpdateTeachingGroup;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Contracts\ClassDeactivationCheck;
use Modules\Academic\Contracts\ClassDeactivationCheckRegistry;
use Modules\Academic\Contracts\ClassSubjectRemovalCheck;
use Modules\Academic\Contracts\ClassSubjectRemovalCheckRegistry;
use Modules\Academic\Contracts\SectionEnrollmentCounter;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\ClassNameGenerator;
use Modules\Academic\Services\ClassNamePatternValidator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

it('creates academic classes copying active template subjects, validates group mapping, tracks, and duplicates', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $inst = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branch);

    inTenant($org, static function () use ($inst, $branch, $owner): void {
        Tenancy::current()->activeBranchId = (int) $branch->id;
        $inst->update(['type' => InstitutionType::SchoolAndCollege, 'curriculum' => InstitutionCurriculum::Dual]);
        app(ApplyAcademicTemplate::class)->execute($inst, InstitutionCurriculum::Dual, (int) $owner->id);

        $session = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::Common,
            'name' => '2026-2027',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Planning,
        ]);

        /** @var EducationLevel $c9 */
        $c9 = EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'C9')->firstOrFail();
        /** @var EducationLevel $c5 */
        $c5 = EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'C5')->firstOrFail();
        /** @var StudyGroup $msci */
        $msci = StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'MSCI')->firstOrFail();
        /** @var StudyGroup $gen */
        $gen = StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'GEN')->firstOrFail();

        // Mark one subject inactive to confirm CreateAcademicClass skips it (Owner Decision G).
        $inactiveSubject = Subject::query()->where('institution_id', $inst->id)->where('code', 'BIO')->firstOrFail();
        $inactiveSubject->update(['is_active' => false]);

        $create = app(CreateAcademicClass::class);
        $class9Sci = $create->execute($branch, $session, $c9, $msci, [], (int) $owner->id);

        expect($class9Sci->name)->toBe('Class 9 Science')
            ->and($class9Sci->name_ur)->toBe('جماعت نہم سائنس')
            ->and((int) $class9Sci->branch_id)->toBe((int) $branch->id);

        $expectedCount = StudyGroupSubject::query()
            ->where('study_group_id', $msci->id)
            ->where('education_level_id', $c9->id)
            ->where('subject_id', '!=', $inactiveSubject->id)
            ->count();
        expect(ClassSubject::query()->where('academic_class_id', $class9Sci->id)->count())->toBe($expectedCount)
            ->and(ClassSubject::query()->where('academic_class_id', $class9Sci->id)->where('subject_id', $inactiveSubject->id)->exists())->toBeFalse();

        assertAudited('academic.class.created', $class9Sci);

        // Class 5 uses system group GEN so group part is omitted.
        $class5 = $create->execute($branch, $session, $c5, $gen, [], (int) $owner->id);
        expect($class5->name)->toBe('Class 5');

        // Duplicate active class refused.
        expect(static fn () => $create->execute($branch, $session, $c9, $msci, [], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Level not offered by group refused (C5 with MSCI).
        expect(static fn () => $create->execute($branch, $session, $c5, $msci, [], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Track mismatch refused (national session vs Cambridge O1).
        $natSession = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::National,
            'name' => 'NAT-2027',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
            'status' => SessionStatus::Planning,
        ]);
        $o1 = EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'O1')->firstOrFail();
        $olvl = StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'OLVL')->firstOrFail();
        expect(static fn () => $create->execute($branch, $natSession, $o1, $olvl, [], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Cross-institution mismatch refused.
        $instB = Institution::factory()->create();
        $branchB = Branch::factory()->forInstitution($instB)->create();
        Tenancy::current()->allowedBranchIds = [...Tenancy::current()->allowedBranchIds, (int) $branchB->id];
        expect(static fn () => $create->execute($branchB, $session, $c9, $msci, [], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Changing a study group later does not touch existing class subjects (BR-ACD-08).
        $beforeCount = ClassSubject::query()->where('academic_class_id', $class9Sci->id)->count();
        app(UpdateStudyGroup::class)->execute($msci, [
            'name' => 'Updated Science',
            'name_ur' => 'سائنس جدید',
            'short_name' => 'Sci',
            'short_name_ur' => 'سائنس',
            'track' => AcademicTrack::National,
        ], (int) $owner->id);
        expect(ClassSubject::query()->where('academic_class_id', $class9Sci->id)->count())->toBe($beforeCount)
            ->and($class9Sci->fresh()->name)->toBe('Class 9 Science');

        // Deactivate class cascades to active section and teaching group; inactive duplicate offers reactivation.
        $eng = Subject::query()->where('institution_id', $inst->id)->where('code', 'ENG')->firstOrFail();
        $sec = app(CreateSection::class)->execute($class9Sci, ['name' => 'A', 'capacity' => 40], (int) $owner->id);
        $tg = app(CreateTeachingGroup::class)->execute($class9Sci, $eng, ['name' => 'ENG Set 1', 'capacity' => 25], (int) $owner->id);

        app(DeactivateAcademicClass::class)->execute($class9Sci, (int) $owner->id, 'Retiring unused class');
        expect($class9Sci->fresh()->is_active)->toBeFalse()
            ->and($sec->fresh()->is_active)->toBeFalse()
            ->and($tg->fresh()->is_active)->toBeFalse();

        // Creating inactive duplicate yields class_exists_inactive (not DB error).
        try {
            $create->execute($branch, $session, $c9, $msci, [], (int) $owner->id);
            $this->fail('Expected DomainRuleViolation for inactive duplicate class.');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('academic.class_exists_inactive');
        }

        // Reactivate class leaves children inactive (Owner Decision A).
        app(ReactivateAcademicClass::class)->execute($class9Sci, (int) $owner->id);
        expect($class9Sci->fresh()->is_active)->toBeTrue()
            ->and($sec->fresh()->is_active)->toBeFalse()
            ->and($tg->fresh()->is_active)->toBeFalse();

        // ClassNameGenerator omits group for O Level (only group mapped to O1).
        $names = app(ClassNameGenerator::class)->generate($o1, $olvl);
        expect($names['name'])->toBe($o1->displayName('en'))
            ->and($names['name_ur'])->toBe($o1->displayName('ur'));
    });
});

it('validates class name pattern setting and section wings, shifts, rooms, and capacity', function (): void {
    $validator = new ClassNamePatternValidator;
    expect($validator->validate('{level} - {group}'))->toBe('{level} - {group}')
        ->and(static fn () => $validator->validate('{group} only'))->toThrow(DomainRuleViolation::class)
        ->and(static fn () => $validator->validate('{level} {unknown}'))->toThrow(DomainRuleViolation::class)
        ->and(static fn () => $validator->validate('{level} {'))->toThrow(DomainRuleViolation::class);

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $inst = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branch);

    inTenant($org, static function () use ($inst, $branch, $owner): void {
        Tenancy::current()->activeBranchId = (int) $branch->id;
        $session = AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'status' => SessionStatus::Planning]);
        $level = EducationLevel::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::Common]);
        $group = StudyGroup::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::Common, 'is_system' => true]);
        StudyGroupLevel::query()->create(['study_group_id' => $group->id, 'education_level_id' => $level->id]);
        $class = app(CreateAcademicClass::class)->execute($branch, $session, $level, $group, [], (int) $owner->id);

        // Empty available_wings defaults to combined; 0 shifts saves NULL.
        Shift::query()->where('branch_id', $branch->id)->delete();
        $branch->update(['available_wings' => []]);
        $secA = app(CreateSection::class)->execute($class, ['name' => 'A', 'capacity' => 30], (int) $owner->id);
        expect($secA->wing)->toBe(SectionWing::Combined)
            ->and($secA->shift_id)->toBeNull();

        // Duplicate name refused; capacity < 1 refused.
        expect(static fn () => app(CreateSection::class)->execute($class, ['name' => 'A', 'capacity' => 30], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => app(CreateSection::class)->execute($class, ['name' => 'B', 'capacity' => 0], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Multi-wing requires wing and rejects unavailable wing.
        $branch->update(['available_wings' => ['boys', 'girls']]);
        expect(static fn () => app(CreateSection::class)->execute($class, ['name' => 'B', 'capacity' => 30], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => app(CreateSection::class)->execute($class, ['name' => 'B', 'capacity' => 30, 'wing' => SectionWing::Combined], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Single shift auto-fills; multiple shifts require choice; room is shareable and inactive room refused.
        $shift1 = Shift::factory()->create(['name' => 'Early Morning', 'is_default' => true]);
        $room1 = Room::factory()->create(['code' => 'R1', 'is_active' => true]);
        $roomInactive = Room::factory()->create(['code' => 'R-OFF', 'is_active' => false]);
        $secB = app(CreateSection::class)->execute($class, ['name' => 'B', 'capacity' => 35, 'wing' => SectionWing::Boys, 'room' => $room1], (int) $owner->id);
        $secC = app(CreateSection::class)->execute($class, ['name' => 'C', 'capacity' => 35, 'wing' => SectionWing::Girls, 'room' => $room1], (int) $owner->id);
        expect($secB->shift_id)->toBe($shift1->id)->and($secC->room_id)->toBe($room1->id);

        Shift::factory()->create(['name' => 'Afternoon', 'is_default' => false]);
        expect(static fn () => app(CreateSection::class)->execute($class, ['name' => 'D', 'capacity' => 30, 'wing' => SectionWing::Boys], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => app(CreateSection::class)->execute($class, ['name' => 'D', 'capacity' => 30, 'wing' => SectionWing::Boys, 'shift' => $shift1, 'room' => $roomInactive], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Fake SectionEnrollmentCounter refuses capacity below active strength (BR-ACD-07).
        app()->instance(SectionEnrollmentCounter::class, new class implements SectionEnrollmentCounter
        {
            public function countActive(Section $section): int
            {
                return 25;
            }

            public function countActiveMany(array $sectionIds): array
            {
                return array_fill_keys($sectionIds, 25);
            }
        });
        expect(static fn () => app(UpdateSection::class)->execute($secB, ['capacity' => 20], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Deactivate & reactivate section; inactive duplicate yields section_name_exists_inactive.
        app(DeactivateSection::class)->execute($secB, (int) $owner->id);
        try {
            app(CreateSection::class)->execute($class, ['name' => 'B', 'capacity' => 30, 'wing' => SectionWing::Boys, 'shift' => $shift1], (int) $owner->id);
            $this->fail('Expected inactive duplicate error.');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('academic.section_name_exists_inactive');
        }
        app(ReactivateSection::class)->execute($secB, (int) $owner->id);
        expect($secB->fresh()->is_active)->toBeTrue();

        // ClassDeactivationCheckRegistry blocks both DeactivateSection and DeactivateAcademicClass.
        app(ClassDeactivationCheckRegistry::class)->register(new class implements ClassDeactivationCheck
        {
            public function key(): string
            {
                return 'fake_student_enrollments';
            }

            public function checkClass(AcademicClass $class): ?string
            {
                return 'Class has active students.';
            }

            public function checkSection(Section $section): ?string
            {
                return 'Section has active students.';
            }
        });
        expect(static fn () => app(DeactivateSection::class)->execute($secB, (int) $owner->id))->toThrow(DomainRuleViolation::class)
            ->and(static fn () => app(DeactivateAcademicClass::class)->execute($class, (int) $owner->id))->toThrow(DomainRuleViolation::class);
    });
});

it('enforces class subject checks, teaching group rules, session editability, and study group deletion guards', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $inst = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branch);

    inTenant($org, static function () use ($inst, $branch, $owner): void {
        Tenancy::current()->activeBranchId = (int) $branch->id;
        $session = AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'status' => SessionStatus::Active]);
        $level = EducationLevel::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National]);
        $group = StudyGroup::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'name' => 'Custom Sci', 'name_ur' => 'کسٹم سائنس']);
        StudyGroupLevel::query()->create(['study_group_id' => $group->id, 'education_level_id' => $level->id]);
        StudyGroupElectiveBucket::query()->create([
            'study_group_id' => $group->id,
            'education_level_id' => $level->id,
            'bucket_code' => 'sci_opt',
            'label' => 'Science option',
            'min_choices' => 1,
            'max_choices' => 1,
        ]);
        $subIn = Subject::factory()->create(['institution_id' => $inst->id, 'code' => 'MTH1']);
        $subOut = Subject::factory()->create(['institution_id' => $inst->id, 'code' => 'ART1']);

        $class = app(CreateAcademicClass::class)->execute($branch, $session, $level, $group, [], (int) $owner->id);

        // Real AcademicClassUsage sees session classes and active level usage.
        $usage = app(AcademicClassUsage::class);
        expect($usage->sessionHasClasses($session))->toBeTrue()
            ->and($usage->levelUsedByActiveSession($level))->toBeTrue();
        expect(static fn () => app(DeactivateEducationLevel::class)->execute($level, (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);

        // Add class subject with invalid bucket refused; valid bucket passes.
        $csAction = app(UpdateClassSubjects::class);
        expect(static fn () => $csAction->add($class, $subIn, ['requirement' => SubjectRequirement::Elective, 'elective_bucket' => 'missing', 'periods_per_week' => 5], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);
        $csRow = $csAction->add($class, $subIn, ['requirement' => SubjectRequirement::Elective, 'elective_bucket' => 'sci_opt', 'periods_per_week' => 5], (int) $owner->id);

        // Teaching group subject must be an active class subject.
        expect(static fn () => app(CreateTeachingGroup::class)->execute($class, $subOut, ['name' => 'Art Set 1'], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);
        $tg = app(CreateTeachingGroup::class)->execute($class, $subIn, ['name' => 'Math Set 1', 'capacity' => 25], (int) $owner->id);
        app(UpdateTeachingGroup::class)->execute($tg, ['name' => 'Math Set A', 'capacity' => 28], (int) $owner->id);

        // Removing class subject refused while active teaching group uses it.
        expect(static fn () => $csAction->remove($csRow, (int) $owner->id))->toThrow(DomainRuleViolation::class);
        app(DeactivateTeachingGroup::class)->execute($tg, (int) $owner->id);

        // ClassSubjectRemovalCheckRegistry blocks removal too.
        app(ClassSubjectRemovalCheckRegistry::class)->register(new class implements ClassSubjectRemovalCheck
        {
            public function key(): string
            {
                return 'fake_student_subjects';
            }

            public function check(ClassSubject $classSubject): ?string
            {
                return 'Students take this subject.';
            }
        });
        expect(static fn () => $csAction->remove($csRow, (int) $owner->id))->toThrow(DomainRuleViolation::class);

        // Closing session blocks create/reactivate, still allows editing existing records.
        $session->update(['status' => SessionStatus::Closing]);
        expect(static fn () => app(ReactivateTeachingGroup::class)->execute($tg, (int) $owner->id))->toThrow(DomainRuleViolation::class)
            ->and(static fn () => app(CreateSection::class)->execute($class, ['name' => 'Z', 'capacity' => 30], (int) $owner->id))->toThrow(DomainRuleViolation::class);
        app(UpdateAcademicClass::class)->execute($class, ['name' => 'Closing Rename', 'name_ur' => 'ترمیم شدہ'], (int) $owner->id);
        expect($class->fresh()->name)->toBe('Closing Rename');

        // DeleteStudyGroup and DetachStudyGroupLevel refused while open-session class exists.
        expect(static fn () => app(DeleteStudyGroup::class)->execute($group, (int) $owner->id))->toThrow(DomainRuleViolation::class)
            ->and(static fn () => app(DetachStudyGroupLevel::class)->execute($group, $level, (int) $owner->id))->toThrow(DomainRuleViolation::class);

        // Once closed, edits are refused; group can be deleted and closed-session class STILL shows its group name.
        $session->update(['status' => SessionStatus::Closed]);
        expect(static fn () => app(UpdateAcademicClass::class)->execute($class, ['name' => 'Nope', 'name_ur' => 'نہیں'], (int) $owner->id))
            ->toThrow(DomainRuleViolation::class);
        app(DeleteStudyGroup::class)->execute($group, (int) $owner->id);
        expect($class->fresh(['studyGroup'])->studyGroup?->name)->toBe('Custom Sci');
    });
});
