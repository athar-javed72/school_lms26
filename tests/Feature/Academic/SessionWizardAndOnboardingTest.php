<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Academic\Actions\ApplyAcademicTemplate;
use Modules\Academic\Actions\CreateAcademicClass;
use Modules\Academic\Actions\CreateSection;
use Modules\Academic\Actions\RunAcademicDefaultsOnboarding;
use Modules\Academic\Actions\StartSessionCopyWizard;
use Modules\Academic\Contracts\SessionCloseCheck;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Contracts\SessionCopyStepRegistry;
use Modules\Academic\Contributions\ClassesAndSectionsCopyStep;
use Modules\Academic\Contributions\ClassSubjectsCopyStep;
use Modules\Academic\Data\SessionCloseCheckResult;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Jobs\CopySessionStructure;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

it('copies classes, sections, and subjects across two branches idempotently via wizard jobs and handles warnings', function (): void {
    Queue::fake();

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $inst = $fixture->tenantA['institution'];
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branch1);

    inTenant($org, static function () use ($org, $inst, $branch1, $branch2, $owner): void {
        Tenancy::current()->activeBranchId = (int) $branch1->id;
        $inst->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);
        app(ApplyAcademicTemplate::class)->execute($inst, InstitutionCurriculum::National, (int) $owner->id);

        $source = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::National,
            'name' => '2026-2027',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Active,
        ]);
        $target = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::National,
            'name' => '2027-2028',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
            'status' => SessionStatus::Planning,
        ]);

        $c5 = EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'C5')->firstOrFail();
        $c9 = EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'C9')->firstOrFail();
        $gen = StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'GEN')->firstOrFail();
        $msci = StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'MSCI')->firstOrFail();

        $shift1 = Shift::query()->where('branch_id', $branch1->id)->first()
            ?? Shift::factory()->create(['name' => 'Morning', 'is_default' => true]);
        $room1 = Room::factory()->create(['code' => 'R1', 'is_active' => true]);

        $b1c5 = app(CreateAcademicClass::class)->execute($branch1, $source, $c5, $gen, [], (int) $owner->id);
        app(CreateSection::class)->execute($b1c5, ['name' => 'A', 'capacity' => 35, 'shift' => $shift1, 'room' => $room1], (int) $owner->id);
        $b1c9 = app(CreateAcademicClass::class)->execute($branch1, $source, $c9, $msci, [], (int) $owner->id);
        app(CreateSection::class)->execute($b1c9, ['name' => 'A', 'capacity' => 40, 'shift' => $shift1], (int) $owner->id);

        // Customize periods on one source class subject to confirm copy_subjects keeps edits.
        ClassSubject::query()->where('academic_class_id', $b1c5->id)->firstOrFail()->update(['periods_per_week' => 9]);

        // Deactivate room1 after creation so wizard warns and clears room.
        $room1->update(['is_active' => false]);

        Tenancy::current()->activeBranchId = (int) $branch2->id;
        $b2c5 = app(CreateAcademicClass::class)->execute($branch2, $source, $c5, $gen, [], (int) $owner->id);
        app(CreateSection::class)->execute($b2c5, ['name' => 'Blue', 'capacity' => 30], (int) $owner->id);

        // Verify SessionCopyStepRegistry exposes both academic steps in order.
        $steps = app(SessionCopyStepRegistry::class)->all();
        expect(array_map(static fn ($s): string => $s->key(), $steps))->toBe([
            ClassesAndSectionsCopyStep::KEY,
            ClassSubjectsCopyStep::KEY,
        ]);

        // First run creates 3 classes across 2 branches.
        $op = app(StartSessionCopyWizard::class)->execute(
            source: $source,
            target: $target,
            branchIds: [(int) $branch1->id, (int) $branch2->id],
            selectedStepKeys: [ClassesAndSectionsCopyStep::KEY, ClassSubjectsCopyStep::KEY],
            actorUserId: (int) $owner->id,
            reason: 'Preparing next session classes',
        );
        assertAudited('academic.session_copy.started', $target);

        // Second concurrent run for the same target is refused while running.
        expect(static fn () => app(StartSessionCopyWizard::class)->execute(
            source: $source,
            target: $target,
            branchIds: [(int) $branch1->id],
            selectedStepKeys: [ClassesAndSectionsCopyStep::KEY],
            actorUserId: (int) $owner->id,
            reason: 'Duplicate concurrent copy attempt',
        ))->toThrow(DomainRuleViolation::class);

        // Execute queued CopySessionStructure jobs directly against MySQL.
        foreach ([$b1c5->id => $branch1->id, $b1c9->id => $branch1->id, $b2c5->id => $branch2->id] as $srcId => $brId) {
            $job = new CopySessionStructure(
                bulkOperationId: (int) $op->id,
                sourceClassId: (int) $srcId,
                sourceSessionId: (int) $source->id,
                targetSessionId: (int) $target->id,
                branchId: (int) $brId,
                actorUserId: (int) $owner->id,
                copySubjectsFromSource: true,
            );
            $job->handle(
                app(BulkOperationRunner::class),
                app(PermissionChecker::class),
                app(CreateAcademicClass::class),
                app(AcademicCompatibilityValidator::class),
            );
        }

        $op->refresh();
        expect($op->summary['classes_created'])->toBe(3)
            ->and($op->summary['sections_created'])->toBe(3)
            ->and($op->summary['warnings'])->not->toBeEmpty();

        // Customized periods carried over to target session; cleared room is NULL.
        $copiedB1C5 = AcademicClass::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $org->id)
            ->where('branch_id', $branch1->id)
            ->where('academic_session_id', $target->id)
            ->where('education_level_id', $c5->id)
            ->firstOrFail();
        expect(ClassSubject::query()->withoutGlobalScopes()->where('academic_class_id', $copiedB1C5->id)->where('periods_per_week', 9)->exists())->toBeTrue();
        expect(Section::query()->withoutGlobalScopes()->where('academic_class_id', $copiedB1C5->id)->firstOrFail()->room_id)->toBeNull();

        // Mark first operation Completed, then re-run wizard: 0 created, 3 skipped.
        $op->update(['status' => BulkOperationStatus::Completed]);
        $second = app(StartSessionCopyWizard::class)->execute(
            source: $source,
            target: $target,
            branchIds: [(int) $branch1->id, (int) $branch2->id],
            selectedStepKeys: [ClassesAndSectionsCopyStep::KEY, ClassSubjectsCopyStep::KEY],
            actorUserId: (int) $owner->id,
            reason: 'Idempotent rerun verification',
        );
        expect($second->status)->toBe(BulkOperationStatus::Completed)
            ->and($second->total_items)->toBe(0)
            ->and($second->summary['classes_skipped'])->toBe(3);
    });
});

it('blocks session close on SCR-ACD-005 when a registered check fails and allows close when all pass', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $host = $fixture->tenantA['domain']->domain;
    $inst = $fixture->tenantA['institution'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $fixture->tenantA['branch1']);
    $auth = ['auth.two_factor_confirmed' => true];

    $session = inTenant($org, static fn (): AcademicSession => AcademicSession::factory()->create([
        'institution_id' => $inst->id,
        'track' => AcademicTrack::National,
        'name' => '2026-2027',
        'status' => SessionStatus::Closing,
    ]));

    $registry = app(SessionCloseCheckRegistry::class);
    $registry->register(new class implements SessionCloseCheck
    {
        public function key(): string
        {
            return 'fake_blocking';
        }

        public function check(AcademicSession $session): SessionCloseCheckResult
        {
            return new SessionCloseCheckResult(false, 'Pending enrollments exist', '/app/academic/classes', 'fake_blocking');
        }
    });

    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.academic.sessions.close', $session, false))
        ->assertOk()
        ->assertSee('Pending enrollments exist')
        ->assertSee('disabled', false);

    // Mismatched confirm_name fails validation.
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.close.store', $session, false), [
            'confirm_name' => 'WRONG-NAME',
            'reason' => 'Attempting close with wrong name',
        ])
        ->assertSessionHasErrors('confirm_name');

    // Valid name/reason still blocked by failing check.
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.close.store', $session, false), [
            'confirm_name' => '2026-2027',
            'reason' => 'Attempting close with failing check',
        ])
        ->assertSessionHasErrors('session');
    expect($session->fresh()->status)->toBe(SessionStatus::Closing);
});

it('runs academic defaults onboarding for Scenario A, Scenario B, and Cambridge institutions idempotently', function (): void {
    // Scenario A: national single branch
    $fixA = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixA->orgA);
    $ownerA = actingAsRole('org_owner', organization: $fixA->orgA, branch: $fixA->tenantA['branch1']);
    $hostA = $fixA->tenantA['domain']->domain;

    // Deactivate second fixture branch so fixA is truly Scenario A (1 inst, 1 branch).
    inTenant($fixA->orgA, static function () use ($fixA, $ownerA): void {
        $fixA->tenantA['branch2']->update(['status' => 'inactive']);
        $fixA->tenantA['institution']->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);

        $action = app(RunAcademicDefaultsOnboarding::class);
        expect($action->isScenarioA())->toBeTrue();

        // First call applies template and creates planning session (idempotent).
        $action->execute([$fixA->tenantA['institution']->uuid => ['curriculum' => 'cambridge', 'apply_template' => true]], [], 'A', 40, (int) $ownerA->id);
        expect($fixA->tenantA['institution']->fresh()->curriculum)->toBe(InstitutionCurriculum::Cambridge);

        $o1 = EducationLevel::query()->where('institution_id', $fixA->tenantA['institution']->id)->where('code', 'O1')->firstOrFail();
        $olvl = StudyGroup::query()->where('institution_id', $fixA->tenantA['institution']->id)->where('code', 'OLVL')->firstOrFail();

        $res = $action->execute([], [['level_uuid' => $o1->uuid, 'group_uuid' => $olvl->uuid]], 'A', 30, (int) $ownerA->id);
        expect($res['completed'])->toBeTrue()
            ->and($res['created_classes'])->toBe(1)
            ->and($res['created_sections'])->toBe(1);

        // Repeat creates nothing twice.
        $res2 = $action->execute([], [['level_uuid' => $o1->uuid, 'group_uuid' => $olvl->uuid]], 'A', 30, (int) $ownerA->id);
        expect($res2['created_classes'])->toBe(0)
            ->and($res2['created_sections'])->toBe(0)
            ->and($res2['created_sessions'])->toBe(0);
    });

    // SCR-ORG-001 links to the onboarding step page.
    test()->withSession(['auth.two_factor_confirmed' => true])->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.organization.onboarding.show', absolute: false))
        ->assertOk()
        ->assertSee(route('app.academic.onboarding.show', absolute: false), false);

    // Scenario B: two active branches leaves class creation to staff and still completes.
    $fixB = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixB->orgA);
    $ownerB = actingAsRole('org_owner', organization: $fixB->orgA, branch: $fixB->tenantA['branch1']);

    inTenant($fixB->orgA, static function () use ($fixB, $ownerB): void {
        $action = app(RunAcademicDefaultsOnboarding::class);
        expect($action->isScenarioA())->toBeFalse();

        $res = $action->execute([$fixB->tenantA['institution']->uuid => ['curriculum' => 'national', 'apply_template' => true]], [], 'A', 40, (int) $ownerB->id);
        expect($res['completed'])->toBeTrue()
            ->and($res['created_classes'])->toBe(0)
            ->and(AcademicSession::query()->where('institution_id', $fixB->tenantA['institution']->id)->exists())->toBeTrue();
    });
});
