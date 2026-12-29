<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Actions\ApplyAcademicTemplate;
use Modules\Academic\Actions\CreateAcademicClass;
use Modules\Academic\Actions\CreateSection;
use Modules\Academic\Actions\CreateTeachingGroup;
use Modules\Academic\Contributions\ClassesAndSectionsImportDefinition;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Http\Middleware\SetBranchContext;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

function grantBranchRole(User $user, string $slug, Branch $branch): void
{
    inTenant($user->organization_id, static function () use ($user, $slug, $branch): void {
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'P03.2 branch role test assignment',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        app(PermissionCache::class)->bumpUserVersion((int) $user->id);
    });
}

it('enforces branch isolation (404 outside access, 403 view-only branch), assigned staff visibility, and session switcher banners', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $host = $fixture->tenantA['domain']->domain;
    $inst = $fixture->tenantA['institution'];
    $branchA = $fixture->tenantA['branch1'];
    $branchB = $fixture->tenantA['branch2'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branchA);
    $auth = ['auth.two_factor_confirmed' => true];

    $setup = inTenant($org, static function () use ($inst, $branchA, $branchB, $owner): array {
        $inst->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);
        app(ApplyAcademicTemplate::class)->execute($inst, InstitutionCurriculum::National, (int) $owner->id);

        $active = AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'name' => '2026-2027', 'status' => SessionStatus::Active]);
        $closed = AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'name' => '2025-2026', 'starts_on' => '2025-04-01', 'ends_on' => '2026-03-31', 'status' => SessionStatus::Closed]);

        $c5 = EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'C5')->firstOrFail();
        $gen = StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'GEN')->firstOrFail();
        $eng = Subject::query()->where('institution_id', $inst->id)->where('code', 'ENG')->firstOrFail();

        Tenancy::current()->activeBranchId = (int) $branchA->id;
        $classA = app(CreateAcademicClass::class)->execute($branchA, $active, $c5, $gen, ['name' => 'Branch A Class 5', 'name_ur' => 'شاخ اے پنجم'], (int) $owner->id);
        $secA = app(CreateSection::class)->execute($classA, ['name' => 'A', 'capacity' => 35], (int) $owner->id);
        $tgA = app(CreateTeachingGroup::class)->execute($classA, $eng, ['name' => 'A ENG Set 1'], (int) $owner->id);

        Tenancy::current()->activeBranchId = (int) $branchB->id;
        $classB = app(CreateAcademicClass::class)->execute($branchB, $active, $c5, $gen, ['name' => 'Branch B Class 5', 'name_ur' => 'شاخ بی پنجم'], (int) $owner->id);
        $secB = app(CreateSection::class)->execute($classB, ['name' => 'B', 'capacity' => 35], (int) $owner->id);

        return compact('active', 'closed', 'classA', 'secA', 'tgA', 'classB', 'secB');
    });

    // Principal of Branch A ONLY: cannot see Branch B class/section and gets 404 on Branch B ULID.
    $principalA = User::factory()->inOrganization($org)->create(['preferred_branch_id' => $branchA->id]);
    grantBranchRole($principalA, 'principal', $branchA);

    test()->withSession($auth)->actingAs($principalA)
        ->get("http://{$host}".route('app.academic.classes.index', absolute: false))
        ->assertOk()
        ->assertSee('Branch A Class 5')
        ->assertDontSee('Branch B Class 5');

    test()->withSession($auth)->actingAs($principalA)
        ->get("http://{$host}".route('app.academic.classes.show', $setup['classB'], false))
        ->assertNotFound();

    // Mixed user: principal in Branch A, subject_teacher in Branch B.
    $mixed = User::factory()->inOrganization($org)->create(['preferred_branch_id' => $branchB->id]);
    grantBranchRole($mixed, 'principal', $branchA);
    grantBranchRole($mixed, 'subject_teacher', $branchB);

    // Subject teacher in B SEES B's rows (Owner Decision I), but gets 403 trying to edit B.
    test()->withSession($auth)->actingAs($mixed)
        ->get("http://{$host}".route('app.academic.classes.show', $setup['classB'], false))
        ->assertOk()
        ->assertSee('Branch B Class 5');
    test()->withSession($auth)->actingAs($mixed)
        ->put("http://{$host}".route('app.academic.classes.update', $setup['classB'], false), [
            'name' => 'Tamper',
            'name_ur' => 'غلط',
        ])
        ->assertForbidden();

    // Switch active branch to A -> can update A.
    test()->withSession($auth + [SetBranchContext::SESSION_ACTIVE_BRANCH => $branchA->id])->actingAs($mixed)
        ->put("http://{$host}".route('app.academic.classes.update', $setup['classA'], false), [
            'name' => 'Branch A Renamed',
            'name_ur' => 'شاخ اے تبدیل شدہ',
        ])
        ->assertRedirect();
    expect($setup['classA']->fresh()->name)->toBe('Branch A Renamed');

    // Session switcher: switch to closed session shows exact D09 banner.
    test()->withSession($auth + [SetBranchContext::SESSION_ACTIVE_BRANCH => $branchA->id])->actingAs($owner)
        ->post("http://{$host}".route('app.academic.session_context.switch', absolute: false), [
            'institution_uuid' => $inst->uuid,
            'session_uuid' => $setup['closed']->uuid,
        ])
        ->assertRedirect();

    test()->withSession($auth + [
        SetBranchContext::SESSION_ACTIVE_BRANCH => $branchA->id,
        'academic.selected_sessions' => [$inst->id => $setup['closed']->id],
    ])->actingAs($owner)
        ->get("http://{$host}".route('app.academic.classes.index', absolute: false))
        ->assertOk()
        ->assertSee('You are viewing session 2025-2026 (closed). Records are read-only.');

    // All-branches mode shows branch column and hides create controls.
    test()->withSession($auth + [SetBranchContext::SESSION_ALL_BRANCHES => true])->actingAs($owner)
        ->get("http://{$host}".route('app.academic.classes.index', absolute: false))
        ->assertOk()
        ->assertSee($branchA->name)
        ->assertSee($branchB->name)
        ->assertDontSee('id="new_class_level"', false);

    // Urdu screens render cleanly with zero raw keys and exact D09 Urdu banner.
    $owner->forceFill(['locale' => 'ur'])->save();
    test()->withSession($auth + [
        SetBranchContext::SESSION_ALL_BRANCHES => false,
        SetBranchContext::SESSION_ACTIVE_BRANCH => $branchA->id,
        'academic.selected_sessions' => [$inst->id => $setup['closed']->id],
    ])->actingAs($owner)
        ->get("http://{$host}".route('app.academic.classes.index', absolute: false))
        ->assertOk()
        ->assertDontSee('academic::')
        ->assertSee('آپ سیشن 2025-2026 (بند) دیکھ رہے ہیں۔ ریکارڈ صرف دیکھنے کے لیے ہیں۔');

    test()->withSession($auth + [SetBranchContext::SESSION_ACTIVE_BRANCH => $branchA->id])->actingAs($owner)
        ->get("http://{$host}".route('app.academic.classes.show', ['academicClass' => $setup['classA'], 'tab' => 'subjects'], false))
        ->assertOk()
        ->assertDontSee('academic::');
    test()->withSession($auth + [SetBranchContext::SESSION_ACTIVE_BRANCH => $branchA->id])->actingAs($owner)
        ->get("http://{$host}".route('app.academic.teaching_groups.show', $setup['tgA'], false))
        ->assertOk()
        ->assertDontSee('academic::');
});

it('imports classes and sections with permission enforcement, track disambiguation, and update mode', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $inst = $fixture->tenantA['institution'];
    $branchA = $fixture->tenantA['branch1'];
    $branchB = $fixture->tenantA['branch2'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branchA);
    $principalA = User::factory()->inOrganization($org)->create(['preferred_branch_id' => $branchA->id]);
    grantBranchRole($principalA, 'principal', $branchA);

    inTenant($org, static function () use ($org, $inst, $branchA, $branchB, $owner, $principalA): void {
        Tenancy::current()->activeBranchId = (int) $branchA->id;
        $inst->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);
        app(ApplyAcademicTemplate::class)->execute($inst, InstitutionCurriculum::National, (int) $owner->id);

        AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'name' => '2026-2027', 'status' => SessionStatus::Planning]);

        $def = app(ClassesAndSectionsImportDefinition::class);
        $ctxA = new ImportContext($org->id, $branchA->id, (int) $principalA->id, 1, '01JP032IMPORT000000000001', 'Y-m-d', 'skip', false, 'en');

        $row = [
            'branch_code' => $branchA->code,
            'session_name' => '2026-2027',
            'level_code' => 'C5',
            'group_code' => 'GEN',
            'class_name' => '',
            'section_name' => 'A',
            'capacity' => '40',
            'shift_name' => '',
            'wing' => '',
            'room_code' => '',
        ];
        expect($def->validateRow($row, $ctxA)->errors)->toBeEmpty();
        $ref = $def->commitRow($row, $ctxA);
        expect($ref->type)->toBe('section')
            ->and(AcademicClass::query()->count())->toBe(1)
            ->and(Section::query()->firstOrFail()->capacity)->toBe(40);

        // Update mode updates capacity only.
        $ctxUpdate = new ImportContext($org->id, $branchA->id, (int) $principalA->id, 2, '01JP032IMPORT000000000002', 'Y-m-d', 'update', true, 'en');
        $row['capacity'] = '45';
        $row['class_name'] = 'Should Not Rename';
        $def->commitRow($row, $ctxUpdate);
        expect(Section::query()->firstOrFail()->capacity)->toBe(45)
            ->and(AcademicClass::query()->firstOrFail()->name)->toBe('Class 5');

        // Branch B is forbidden for principal of Branch A in BOTH validateRow and commitRow.
        $rowB = $row;
        $rowB['branch_code'] = $branchB->code;
        expect(array_column($def->validateRow($rowB, $ctxA)->errors, 'column'))->toContain('branch_code')
            ->and(static fn () => $def->commitRow($rowB, $ctxA))->toThrow(DomainRuleViolation::class);
    });
});
