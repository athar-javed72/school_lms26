<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Contributions\SubjectsImportDefinition;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Models\DocumentTemplate;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @return array{
 *     org: Organization,
 *     host: string,
 *     instA: Institution,
 *     instB: Institution,
 *     branchA: Branch,
 *     branchB: Branch,
 *     sessionA: AcademicSession,
 *     sessionB: AcademicSession,
 *     levelA1: EducationLevel,
 *     levelA2: EducationLevel,
 *     levelB1: EducationLevel,
 *     groupA: StudyGroup,
 *     groupB: StudyGroup,
 *     subjectA: Subject,
 *     subjectB: Subject,
 *     auth: array<string, bool>
 * }
 */
function buildTwoInstitutionFixture(): array
{
    Carbon::setTestNow('2026-04-15 10:00:00');
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($org);

    $instA = $fixture->tenantA['institution'];
    $branchA = $fixture->tenantA['branch1'];

    $data = inTenant($org, static function () use ($instA, $branchA): array {
        $instA->update(['name' => 'Alpha School', 'type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);

        $instB = Institution::factory()->create([
            'name' => 'Beta College',
            'type' => InstitutionType::College,
            'curriculum' => InstitutionCurriculum::National,
            'is_active' => true,
        ]);
        $branchB = Branch::factory()->forInstitution($instB)->create([
            'code' => 'BETA-B1',
            'name' => 'Beta Main Branch',
        ]);

        $sessionA = AcademicSession::factory()->create([
            'institution_id' => $instA->id,
            'track' => AcademicTrack::National,
            'name' => 'ALPHA-2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Planning,
        ]);
        $sessionB = AcademicSession::factory()->create([
            'institution_id' => $instB->id,
            'track' => AcademicTrack::National,
            'name' => 'BETA-2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Planning,
        ]);

        $levelA1 = EducationLevel::factory()->create([
            'institution_id' => $instA->id,
            'code' => 'AL1',
            'name' => 'Alpha Level One',
            'name_ur' => 'الفا درجہ اول',
            'display_order' => 1,
            'stage' => EducationStage::Primary,
            'track' => AcademicTrack::Common,
        ]);
        $levelA2 = EducationLevel::factory()->create([
            'institution_id' => $instA->id,
            'code' => 'AL2',
            'name' => 'Alpha Level Two',
            'name_ur' => 'الفا درجہ دوم',
            'display_order' => 2,
            'stage' => EducationStage::Primary,
            'track' => AcademicTrack::Common,
        ]);
        $levelB1 = EducationLevel::factory()->create([
            'institution_id' => $instB->id,
            'code' => 'BL1',
            'name' => 'Beta Level One',
            'name_ur' => 'بیٹا درجہ اول',
            'display_order' => 1,
            'stage' => EducationStage::HigherSecondary,
            'track' => AcademicTrack::National,
        ]);

        $groupA = StudyGroup::factory()->create([
            'institution_id' => $instA->id,
            'code' => 'AGRP',
            'name' => 'Alpha Science',
            'name_ur' => 'الفا سائنس',
            'track' => AcademicTrack::National,
        ]);
        $groupB = StudyGroup::factory()->create([
            'institution_id' => $instB->id,
            'code' => 'BGRP',
            'name' => 'Beta Commerce',
            'name_ur' => 'بیٹا کامرس',
            'track' => AcademicTrack::National,
        ]);

        $subjectA = Subject::factory()->create([
            'institution_id' => $instA->id,
            'code' => 'APHY',
            'name' => 'Alpha Physics',
            'name_ur' => 'الفا طبیعیات',
            'type' => SubjectType::Theory,
            'default_components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 100]],
        ]);
        $subjectB = Subject::factory()->create([
            'institution_id' => $instB->id,
            'code' => 'BACC',
            'name' => 'Beta Accounting',
            'name_ur' => 'بیٹا اکاؤنٹنگ',
            'type' => SubjectType::Theory,
            'default_components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 100]],
        ]);

        return compact('branchA', 'instB', 'branchB', 'sessionA', 'sessionB', 'levelA1', 'levelA2', 'levelB1', 'groupA', 'groupB', 'subjectA', 'subjectB');
    });

    return array_merge($data, [
        'org' => $org,
        'host' => $host,
        'instA' => $instA,
        'auth' => ['auth.two_factor_confirmed' => true],
    ]);
}

function assignBranchRole(User $user, string $roleSlug, Branch $branch): void
{
    inTenant($user->organization_id, static function () use ($user, $roleSlug, $branch): void {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'DEC-340 fixture role assignment',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        app(PermissionCache::class)->bumpUserVersion((int) $user->id);
    });
}

it('blocks branch-scoped principal of institution A from institution B across all academic write routes and lists', function (): void {
    $f = buildTwoInstitutionFixture();
    $principal = User::factory()->inOrganization($f['org'])->create([
        'preferred_branch_id' => $f['branchA']->id,
    ]);
    assignBranchRole($principal, 'principal', $f['branchA']);

    // Lists show ONLY A and selectors omit B
    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.sessions.index', absolute: false))
        ->assertOk()
        ->assertSee('ALPHA-2026-27')
        ->assertDontSee('BETA-2026-27')
        ->assertSee($f['instA']->uuid)
        ->assertDontSee($f['instB']->uuid);

    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.education_levels.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Level One')
        ->assertDontSee('Beta Level One')
        ->assertDontSee($f['instB']->uuid);

    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.study_groups.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Science')
        ->assertDontSee('Beta Commerce')
        ->assertDontSee($f['instB']->uuid);

    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.subjects.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Physics')
        ->assertDontSee('Beta Accounting')
        ->assertDontSee($f['instB']->uuid);

    // Passing ?institution=B on list shows empty (does not leak B)
    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.sessions.index', ['institution' => $f['instB']->uuid], false))
        ->assertOk()
        ->assertDontSee('BETA-2026-27');

    // Every write route targeting B returns 403
    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.sessions.create', ['institution' => $f['instB']->uuid], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.sessions.store', absolute: false), [
            'institution_uuid' => $f['instB']->uuid,
            'track' => AcademicTrack::National->value,
            'name' => 'BETA-UNAUTH',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.sessions.edit', $f['sessionB'], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionB'], false), ['name' => 'X'])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->delete("http://{$f['host']}".route('app.academic.sessions.destroy', $f['sessionB'], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->get("http://{$f['host']}".route('app.academic.sessions.activate', $f['sessionB'], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.sessions.activate.store', $f['sessionB'], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.sessions.start_closing', $f['sessionB'], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.sessions.close.store', $f['sessionB'], false), [
            'confirm_name' => $f['sessionB']->name,
            'reason' => 'Unauthorized close attempt',
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.education_levels.store', absolute: false), [
            'institution_uuid' => $f['instB']->uuid,
            'code' => 'BL2',
            'name' => 'B2',
            'name_ur' => 'ب2',
            'display_order' => 2,
            'stage' => EducationStage::HigherSecondary->value,
            'track' => AcademicTrack::National->value,
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.study_groups.store', absolute: false), [
            'institution_uuid' => $f['instB']->uuid,
            'code' => 'B2',
            'name' => 'B2',
            'name_ur' => 'ب2',
            'track' => AcademicTrack::National->value,
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.subjects.store', absolute: false), [
            'institution_uuid' => $f['instB']->uuid,
            'code' => 'BX',
            'name' => 'BX',
            'name_ur' => 'ب',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($principal)
        ->put("http://{$f['host']}".route('app.academic.subjects.update', $f['subjectB'], false), [
            'name' => 'Hacked',
            'name_ur' => 'غلط',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertForbidden();

    // Principal DOES work on institution A's session (create/edit/activate)
    app()->instance(AcademicClassUsage::class, new class implements AcademicClassUsage
    {
        public function sessionHasClasses(AcademicSession $session): bool
        {
            return true;
        }

        public function levelUsedByActiveSession(EducationLevel $level): bool
        {
            return false;
        }
    });

    test()->withSession($f['auth'])->actingAs($principal)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionA'], false), [
            'name' => 'ALPHA-RENAMED',
        ])
        ->assertRedirect();
    test()->withSession($f['auth'])->actingAs($principal)
        ->post("http://{$f['host']}".route('app.academic.sessions.activate.store', $f['sessionA'], false))
        ->assertRedirect();

    expect(inTenant($f['org'], static fn (): string => $f['sessionA']->fresh()->name))->toBe('ALPHA-RENAMED')
        ->and(inTenant($f['org'], static fn (): SessionStatus => $f['sessionA']->fresh()->status))->toBe(SessionStatus::Active);

    // Direct PermissionResolver check matches BasePolicy
    inTenant($f['org'], static function () use ($principal, $f): void {
        $checker = app(PermissionChecker::class);
        expect($checker->can($principal, 'academic.session.update', $f['branchA']->id, $f['sessionB']))->toBeFalse()
            ->and($checker->can($principal, 'academic.session.update', $f['branchA']->id, $f['sessionA']))->toBeTrue();
    });
});

it('scopes academic_coordinator of A strictly to A across HTTP routes and subject import', function (): void {
    $f = buildTwoInstitutionFixture();
    $coordinator = User::factory()->inOrganization($f['org'])->create([
        'preferred_branch_id' => $f['branchA']->id,
    ]);
    assignBranchRole($coordinator, 'academic_coordinator', $f['branchA']);

    // Lists show only A
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->get("http://{$f['host']}".route('app.academic.subjects.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Physics')
        ->assertDontSee('Beta Accounting')
        ->assertDontSee($f['instB']->uuid);

    // Allowed on A's subjects
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->post("http://{$f['host']}".route('app.academic.subjects.store', absolute: false), [
            'institution_uuid' => $f['instA']->uuid,
            'code' => 'ACHE',
            'name' => 'Alpha Chemistry',
            'name_ur' => 'الفا کیمیا',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertRedirect();
    expect(inTenant($f['org'], static fn (): bool => Subject::query()->where('institution_id', $f['instA']->id)->where('code', 'ACHE')->exists()))->toBeTrue();

    // Forbidden on B for subjects and all other write routes
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->post("http://{$f['host']}".route('app.academic.subjects.store', absolute: false), [
            'institution_uuid' => $f['instB']->uuid,
            'code' => 'BCHE',
            'name' => 'Beta Chemistry',
            'name_ur' => 'بیٹا کیمیا',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->put("http://{$f['host']}".route('app.academic.subjects.update', $f['subjectB'], false), [
            'name' => 'Tampered',
            'name_ur' => 'غلط',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->post("http://{$f['host']}".route('app.academic.subjects.deactivate', $f['subjectB'], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionB'], false), ['name' => 'X'])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->put("http://{$f['host']}".route('app.academic.education_levels.update', $f['levelB1'], false), [
            'name' => 'X',
            'name_ur' => 'ا',
            'display_order' => 1,
            'stage' => EducationStage::HigherSecondary->value,
            'track' => AcademicTrack::National->value,
        ])
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($coordinator)
        ->put("http://{$f['host']}".route('app.academic.study_groups.update', $f['groupB'], false), [
            'name' => 'X',
            'name_ur' => 'ا',
            'track' => AcademicTrack::National->value,
        ])
        ->assertForbidden();

    // Import allows A and rejects B with the normal institution_required error
    inTenant($f['org'], static function () use ($coordinator, $f): void {
        $definition = app(SubjectsImportDefinition::class);
        $context = new ImportContext(
            organizationId: $f['org']->id,
            branchId: $f['branchA']->id,
            userId: $coordinator->id,
            importJobId: 10,
            importJobUuid: '01JDEC340IMPORT00000000001',
            dateFormat: 'Y-m-d',
            duplicateMode: 'skip',
            updateExisting: true,
            locale: 'en',
        );

        $okRow = $definition->validateRow([
            'institution_name' => 'Alpha School',
            'code' => 'ABIO',
            'name' => 'Alpha Biology',
            'name_ur' => 'الفا حیاتیات',
            'type' => 'theory',
        ], $context);
        expect($okRow->errors)->toBeEmpty();

        $blockedRow = $definition->validateRow([
            'institution_name' => 'Beta College',
            'code' => 'BBIO',
            'name' => 'Beta Biology',
            'name_ur' => 'بیٹا حیاتیات',
            'type' => 'theory',
        ], $context);
        expect(array_column($blockedRow->errors, 'column'))->toContain('institution_name');
        expect(static fn () => $definition->commitRow([
            'institution_name' => 'Beta College',
            'code' => 'BBIO',
            'name' => 'Beta Biology',
            'name_ur' => 'بیٹا حیاتیات',
            'type' => 'theory',
        ], $context))->toThrow(DomainRuleViolation::class);
    });
});

it('allows org_owner on both institutions and lets a principal-in-A / teacher-in-B manage only A', function (): void {
    $f = buildTwoInstitutionFixture();
    $owner = actingAsRole('org_owner', organization: $f['org'], branch: $f['branchA']);

    // org_owner sees and updates both A and B
    test()->withSession($f['auth'])->actingAs($owner)
        ->get("http://{$f['host']}".route('app.academic.sessions.index', absolute: false))
        ->assertOk()
        ->assertSee('ALPHA-2026-27')
        ->assertSee('BETA-2026-27');

    test()->withSession($f['auth'])->actingAs($owner)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionA'], false), ['name' => 'ALPHA-OWN'])
        ->assertRedirect();
    test()->withSession($f['auth'])->actingAs($owner)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionB'], false), ['name' => 'BETA-OWN'])
        ->assertRedirect();

    // Mixed role user: principal in A, subject_teacher in B (active branch set to B to prove active branch alone is not used)
    $mixed = User::factory()->inOrganization($f['org'])->create([
        'preferred_branch_id' => $f['branchB']->id,
    ]);
    assignBranchRole($mixed, 'principal', $f['branchA']);
    assignBranchRole($mixed, 'subject_teacher', $f['branchB']);

    // Views both A and B (principal view on A + subject_teacher DEC-340 view on B)
    test()->withSession($f['auth'])->actingAs($mixed)
        ->get("http://{$f['host']}".route('app.academic.sessions.index', absolute: false))
        ->assertOk()
        ->assertSee('ALPHA-OWN')
        ->assertSee('BETA-OWN');

    // Manages ONLY A even when preferred/active branch is B
    test()->withSession($f['auth'])->actingAs($mixed)
        ->get("http://{$f['host']}".route('app.academic.sessions.create', ['institution' => $f['instA']->uuid], false))
        ->assertOk();
    test()->withSession($f['auth'])->actingAs($mixed)
        ->get("http://{$f['host']}".route('app.academic.sessions.create', ['institution' => $f['instB']->uuid], false))
        ->assertForbidden();
    test()->withSession($f['auth'])->actingAs($mixed)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionA'], false), ['name' => 'ALPHA-MIXED'])
        ->assertRedirect();
    test()->withSession($f['auth'])->actingAs($mixed)
        ->put("http://{$f['host']}".route('app.academic.sessions.update', $f['sessionB'], false), ['name' => 'BETA-MIXED'])
        ->assertForbidden();
});

it('shows institution rows to assigned/own staff roles for view keys while keeping hod subject writes closed', function (string $roleSlug): void {
    $f = buildTwoInstitutionFixture();
    $staff = User::factory()->inOrganization($f['org'])->create([
        'preferred_branch_id' => $f['branchA']->id,
    ]);
    assignBranchRole($staff, $roleSlug, $f['branchA']);

    // View keys show A's actual rows (not empty) and hide B's rows
    test()->withSession($f['auth'])->actingAs($staff)
        ->get("http://{$f['host']}".route('app.academic.sessions.index', absolute: false))
        ->assertOk()
        ->assertSee('ALPHA-2026-27')
        ->assertDontSee('BETA-2026-27');

    test()->withSession($f['auth'])->actingAs($staff)
        ->get("http://{$f['host']}".route('app.academic.education_levels.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Level One')
        ->assertDontSee('Beta Level One');

    test()->withSession($f['auth'])->actingAs($staff)
        ->get("http://{$f['host']}".route('app.academic.study_groups.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Science')
        ->assertDontSee('Beta Commerce');

    test()->withSession($f['auth'])->actingAs($staff)
        ->get("http://{$f['host']}".route('app.academic.subjects.index', absolute: false))
        ->assertOk()
        ->assertSee('Alpha Physics')
        ->assertDontSee('Beta Accounting');

    // Write keys remain forbidden (including hod's assigned-visibility subject create & update until P05.1)
    test()->withSession($f['auth'])->actingAs($staff)
        ->post("http://{$f['host']}".route('app.academic.subjects.store', absolute: false), [
            'institution_uuid' => $f['instA']->uuid,
            'code' => 'HODX',
            'name' => 'Blocked Subject',
            'name_ur' => 'ممنوع',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertForbidden();

    test()->withSession($f['auth'])->actingAs($staff)
        ->put("http://{$f['host']}".route('app.academic.subjects.update', $f['subjectA'], false), [
            'name' => 'Blocked Edit',
            'name_ur' => 'ممنوع',
            'type' => SubjectType::Theory->value,
            'components_input' => 'TH:100',
        ])
        ->assertForbidden();
})->with(['subject_teacher', 'class_teacher', 'hod', 'support_staff']);

it('applies DEC-340 to 0-branch institution grants and institution-scoped document templates while keeping null institution rows unchanged', function (): void {
    $f = buildTwoInstitutionFixture();
    $user = User::factory()->inOrganization($f['org'])->create();

    inTenant($f['org'], static function () use ($f, $user): void {
        $zeroBranchInst = Institution::factory()->create([
            'name' => 'Virtual Zero Branch School',
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::National,
            'is_active' => true,
        ]);
        $zeroSession = AcademicSession::factory()->create([
            'institution_id' => $zeroBranchInst->id,
            'track' => AcademicTrack::National,
            'name' => 'ZERO-2026-27',
        ]);

        $role = Role::query()->where('slug', 'principal')->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Institution,
            'scope_id' => $zeroBranchInst->id,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'Zero-branch institution grant test',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        app(PermissionCache::class)->bumpUserVersion((int) $user->id);

        $checker = app(PermissionChecker::class);
        expect($checker->can($user, 'academic.session.update', null, $zeroSession))->toBeTrue()
            ->and($checker->can($user, 'academic.session.update', null, $f['sessionA']))->toBeFalse();

        // DocumentTemplate with institution_id = B denies principal of zeroBranchInst,
        // while institution_id = NULL stays permitted under existing behaviour when permission matches
        $instBTemplate = DocumentTemplate::factory()->create([
            'institution_id' => $f['instB']->id,
            'document_type' => 'test_certificate',
            'name' => 'Beta Template',
            'locale_mode' => DocumentLocaleMode::En,
        ]);
        $orgTemplate = DocumentTemplate::factory()->create([
            'institution_id' => null,
            'document_type' => 'test_certificate',
            'name' => 'Org Template',
            'locale_mode' => DocumentLocaleMode::En,
        ]);
        $owner = actingAsRole('org_owner', organization: $f['org'], branch: $f['branchA']);
        expect($user->can('view', $instBTemplate))->toBeFalse()
            ->and($checker->can($user, 'document.template.view', null, $orgTemplate))->toBeFalse()
            ->and($checker->can($owner, 'document.template.view', null, $orgTemplate))->toBeTrue();
    });
});
