<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Settings\Actions\UpdateSetting;
use Modules\Settings\Enums\SettingScope;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('exercises session CRUD and lifecycle HTTP endpoints end to end', function (): void {
    Carbon::setTestNow('2026-04-15 10:00:00');
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $auth = ['auth.two_factor_confirmed' => true];
    $inst = $fixture->tenantA['institution'];

    // Store planning session
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.store', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'track' => AcademicTrack::National->value,
            'name' => '2026-2027',
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-06-30',
            'admission_opens_on' => '2026-02-01',
            'admission_closes_on' => '2026-04-30',
            'promotion_date' => '2026-06-30',
        ])
        ->assertRedirect();

    $session = inTenant($fixture->orgA, static fn (): AcademicSession => AcademicSession::query()->where('name', '2026-2027')->firstOrFail());

    // Duplicate planning session returns validation error in session
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.store', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'track' => AcademicTrack::National->value,
            'name' => '2027-2028',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
        ])
        ->assertSessionHasErrors('session');

    // Update planning session name & dates
    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.academic.sessions.update', $session, false), [
            'name' => '2026-2027-A',
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-05-31',
            'admission_opens_on' => '',
        ])
        ->assertRedirect();

    expect($session->fresh()->name)->toBe('2026-2027-A')
        ->and($session->fresh()->ends_on->toDateString())->toBe('2026-05-31');

    // Activation refused while NullAcademicClassUsage returns false
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.activate.store', $session, false), [])
        ->assertSessionHasErrors('activate');

    // Bind fake class usage returning true only for the original session
    $activeSessionId = $session->id;
    app()->instance(AcademicClassUsage::class, new class($activeSessionId) implements AcademicClassUsage
    {
        public function __construct(private readonly int $sessionIdWithClasses) {}

        public function sessionHasClasses(AcademicSession $session): bool
        {
            return $session->id === $this->sessionIdWithClasses;
        }

        public function levelUsedByActiveSession(EducationLevel $level): bool
        {
            return false;
        }
    });

    // Activate via HTTP
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.activate.store', $session, false), [
            'reason' => 'Activating session after classes created',
        ])
        ->assertRedirect();

    expect($session->fresh()->status)->toBe(SessionStatus::Active);

    // Date change after activation rejected via HTTP
    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.academic.sessions.update', $session, false), [
            'starts_on' => '2026-04-10',
        ])
        ->assertSessionHasErrors('session');

    // Delete active session rejected
    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.sessions.destroy', $session, false))
        ->assertSessionHasErrors('session');

    // Start closing without successor fails, then succeeds once successor exists
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.start_closing', $session, false))
        ->assertSessionHasErrors('session');

    $next = inTenant($fixture->orgA, static fn (): AcademicSession => AcademicSession::factory()->create([
        'institution_id' => $inst->id,
        'track' => AcademicTrack::National,
        'name' => '2026-2027-B',
        'starts_on' => '2026-06-01',
        'ends_on' => '2027-03-31',
        'status' => SessionStatus::Planning,
    ]));

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.start_closing', $session, false))
        ->assertRedirect();
    expect($session->fresh()->status)->toBe(SessionStatus::Closing);

    // Close via HTTP (GET checklist SCR-ACD-005 then POST close.store with typed name + reason)
    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.academic.sessions.close', $session, false))
        ->assertOk();

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.sessions.close.store', $session, false), [
            'confirm_name' => $session->fresh()->name,
            'reason' => 'Closing session after term completed',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    expect($session->fresh()->status)->toBe(SessionStatus::Closed);

    // Delete planning successor via HTTP
    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.sessions.destroy', $next, false))
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    inTenant($fixture->orgA, static fn () => expect(AcademicSession::query()->whereKey($next->id)->exists())->toBeFalse());
});

it('exercises education level, progression, study group, bucket, and subject HTTP endpoints', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $auth = ['auth.two_factor_confirmed' => true];
    $inst = $fixture->tenantA['institution'];
    inTenant($fixture->orgA, static fn () => $inst->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]));

    // Create two education levels
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.education_levels.store', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'code' => 'L1',
            'name' => 'Level One',
            'name_ur' => 'درجہ اول',
            'display_order' => 1,
            'stage' => EducationStage::Primary->value,
            'track' => AcademicTrack::Common->value,
            'grade_equivalent' => 1,
        ])
        ->assertRedirect();

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.education_levels.store', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'code' => 'L2',
            'name' => 'Level Two',
            'name_ur' => 'درجہ دوم',
            'display_order' => 2,
            'stage' => EducationStage::Primary->value,
            'track' => AcademicTrack::Common->value,
        ])
        ->assertRedirect();

    [$l1, $l2] = inTenant($fixture->orgA, static fn (): array => [
        EducationLevel::query()->where('code', 'L1')->firstOrFail(),
        EducationLevel::query()->where('code', 'L2')->firstOrFail(),
    ]);

    // Update, move, deactivate
    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.academic.education_levels.update', $l1, false), [
            'name' => 'Level 1 Updated',
            'name_ur' => 'درجہ اول جدید',
            'display_order' => 1,
            'stage' => EducationStage::Primary->value,
            'track' => AcademicTrack::Common->value,
            'is_active' => '1',
        ])
        ->assertRedirect();
    expect($l1->fresh()->name)->toBe('Level 1 Updated');

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.education_levels.move', $l2, false), ['direction' => 'up'])
        ->assertRedirect();
    expect($l2->fresh()->display_order)->toBe(1);

    // Progression store & destroy
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.education_levels.progressions.store', absolute: false), [
            'from_level_uuid' => $l1->uuid,
            'to_level_uuid' => $l2->uuid,
            'track' => AcademicTrack::Common->value,
            'is_default' => '1',
        ])
        ->assertRedirect();
    inTenant($fixture->orgA, static fn () => expect(EducationLevelProgression::query()->count())->toBe(1));

    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.education_levels.progressions.destroy', absolute: false), [
            'from_level_uuid' => $l1->uuid,
            'to_level_uuid' => $l2->uuid,
        ])
        ->assertRedirect();
    inTenant($fixture->orgA, static fn () => expect(EducationLevelProgression::query()->count())->toBe(0));

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.education_levels.deactivate', $l2, false))
        ->assertRedirect();
    expect($l2->fresh()->is_active)->toBeFalse();

    // Subject store (with department), update, deactivate
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.subjects.store', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'code' => 'MTH1',
            'name' => 'Math One',
            'name_ur' => 'ریاضی اول',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
            'department_uuid' => $fixture->tenantA['departmentOrg']->uuid,
            'is_board_subject' => '1',
        ])
        ->assertRedirect();

    $sub = inTenant($fixture->orgA, static fn (): Subject => Subject::query()->where('code', 'MTH1')->firstOrFail());

    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.academic.subjects.update', $sub, false), [
            'name' => 'Math 1 Updated',
            'name_ur' => 'ریاضی اول جدید',
            'type' => SubjectType::TheoryPractical->value,
            'components_input' => 'TH:75,PR:25',
            'department_uuid' => $fixture->tenantA['departmentOrg']->uuid,
            'is_board_subject' => '1',
            'is_active' => '1',
        ])
        ->assertRedirect();
    expect($sub->fresh()->name)->toBe('Math 1 Updated');

    // Study group CRUD, attach/detach level, bucket CRUD, subject mapping CRUD
    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.study_groups.store', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'code' => 'GRP1',
            'name' => 'Group One',
            'name_ur' => 'گروپ اول',
            'track' => AcademicTrack::National->value,
        ])
        ->assertRedirect();
    $group = inTenant($fixture->orgA, static fn (): StudyGroup => StudyGroup::query()->where('code', 'GRP1')->firstOrFail());

    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.academic.study_groups.update', $group, false), [
            'name' => 'Group 1 Updated',
            'name_ur' => 'گروپ اول جدید',
            'track' => AcademicTrack::National->value,
            'is_active' => '1',
        ])
        ->assertRedirect();
    expect($group->fresh()->name)->toBe('Group 1 Updated');

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.study_groups.levels.store', $group, false), [
            'education_level_uuid' => $l1->uuid,
        ])
        ->assertRedirect();

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.study_groups.buckets.store', $group, false), [
            'education_level_uuid' => $l1->uuid,
            'bucket_code' => 'opt_a',
            'label' => 'Option A',
            'label_ur' => 'آپشن اے',
            'min_choices' => 1,
            'max_choices' => 1,
            'timetable_block_label' => 'Block A',
        ])
        ->assertRedirect();

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.study_groups.subjects.store', $group, false), [
            'education_level_uuid' => $l1->uuid,
            'subject_uuid' => $sub->uuid,
            'requirement' => 'elective',
            'elective_bucket' => 'opt_a',
            'default_periods_per_week' => 5,
            'components_input' => 'P1:50,P2:50',
            'default_qualification' => 'a_level',
            'sort_order' => 10,
        ])
        ->assertRedirect();
    inTenant($fixture->orgA, static fn () => expect(StudyGroupSubject::query()->count())->toBe(1));

    // Delete mapping, bucket, detach level, delete group
    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.study_groups.subjects.destroy', [$group, $l1, $sub], false))
        ->assertRedirect();
    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.study_groups.buckets.destroy', [$group, $l1, 'opt_a'], false))
        ->assertRedirect();
    inTenant($fixture->orgA, static fn () => expect(StudyGroupElectiveBucket::query()->count())->toBe(0));
    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.study_groups.levels.destroy', [$group, $l1], false))
        ->assertRedirect();
    test()->withSession($auth)->actingAs($owner)
        ->delete("http://{$host}".route('app.academic.study_groups.destroy', $group, false))
        ->assertRedirect();

    test()->withSession($auth)->actingAs($owner)
        ->post("http://{$host}".route('app.academic.subjects.deactivate', $sub, false))
        ->assertRedirect();
    expect($sub->fresh()->is_active)->toBeFalse();

    // JSON setting validation rejects invalid JSON cleanly
    inTenant($fixture->orgA, static function () use ($fixture, $owner): void {
        expect(static fn () => app(UpdateSetting::class)->execute(
            'academic.session_defaults',
            SettingScope::Organization,
            $fixture->orgA->id,
            '{bad json',
            'testing invalid json',
            $owner->id,
        ))->toThrow(DomainRuleViolation::class);
    });
});
