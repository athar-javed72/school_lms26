<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Academic\Actions\ApplyAcademicTemplate;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('enforces authorization, cross-tenant 404, auditing, and Urdu rendering across all P03.1 academic screens', function (): void {
    $fixture = TwoTenantFixture::create();
    $hostA = $fixture->tenantA['domain']->domain;

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    ActsAsRole::ensureTenantRbacReady($fixture->orgB);

    $ownerA = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $teacherA = actingAsRole('subject_teacher', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);

    [$sessionA, $levelA, $groupA, $subjectA] = inTenant($fixture->orgA, static function () use ($fixture): array {
        $inst = $fixture->tenantA['institution'];
        $inst->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::Dual]);
        app(ApplyAcademicTemplate::class)->execute($inst);

        return [
            AcademicSession::factory()->create(['institution_id' => $inst->id, 'name' => '2026-2027']),
            EducationLevel::query()->where('institution_id', $inst->id)->where('code', 'C9')->firstOrFail(),
            StudyGroup::query()->where('institution_id', $inst->id)->where('code', 'OLVL')->firstOrFail(),
            Subject::query()->where('institution_id', $inst->id)->where('code', 'PHY')->firstOrFail(),
        ];
    });

    [$sessionB, $levelB, $groupB, $subjectB] = inTenant($fixture->orgB, static function () use ($fixture): array {
        $inst = $fixture->tenantB['institution'];

        return [
            AcademicSession::factory()->create(['institution_id' => $inst->id, 'name' => '2026-2027']),
            EducationLevel::factory()->create(['institution_id' => $inst->id, 'code' => 'B9']),
            StudyGroup::factory()->create(['institution_id' => $inst->id, 'code' => 'BGRP']),
            Subject::factory()->create(['institution_id' => $inst->id, 'code' => 'BSUB']),
        ];
    });

    $authSession = ['auth.two_factor_confirmed' => true];

    // Owner gets 200 on all 6 screens (EN)
    foreach ([
        route('app.academic.sessions.index', absolute: false),
        route('app.academic.sessions.create', absolute: false),
        route('app.academic.sessions.edit', $sessionA, absolute: false),
        route('app.academic.sessions.activate', $sessionA, absolute: false),
        route('app.academic.education_levels.index', absolute: false),
        route('app.academic.study_groups.index', ['group' => $groupA->uuid], absolute: false),
        route('app.academic.subjects.index', absolute: false),
    ] as $path) {
        $response = test()->withSession($authSession)->actingAs($ownerA)->get("http://{$hostA}{$path}");
        $response->assertSuccessful();
        expect($response->getContent())->not->toContain('academic::');
    }

    // UI Spec checks in English on OLVL (option block cards, single-subject alternative set) and subjects (TH 75, PR 25)
    $groupsHtml = test()->withSession($authSession)
        ->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.academic.study_groups.index', ['group' => $groupA->uuid], false))
        ->assertSuccessful()
        ->getContent();
    expect($groupsHtml)
        ->toContain('Choose exactly 1')
        ->toContain('Block A')
        ->toContain('or exempt');

    $subjectsHtml = test()->withSession($authSession)
        ->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.academic.subjects.index', absolute: false))
        ->assertSuccessful()
        ->getContent();
    expect($subjectsHtml)->toContain('TH 75')->toContain('PR 25');

    // Urdu screen checks (no raw translation keys, proper RTL & Urdu strings)
    $ownerA->forceFill(['locale' => 'ur'])->save();
    $groupsUr = test()->withSession($authSession)
        ->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.academic.study_groups.index', ['group' => $groupA->uuid, 'locale' => 'ur'], false))
        ->assertSuccessful()
        ->getContent();
    expect($groupsUr)
        ->toContain('lang="ur"')
        ->toContain('dir="rtl"')
        ->toContain('ٹھیک 1 منتخب کریں')
        ->toContain('یا استثنیٰ')
        ->not->toContain('academic::');

    $ownerA->forceFill(['locale' => 'en'])->save();

    // Teacher can view lists (200) but gets 403 on write/manage endpoints
    test()->withSession($authSession)->actingAs($teacherA)->get("http://{$hostA}".route('app.academic.sessions.index', absolute: false))->assertSuccessful();
    test()->withSession($authSession)->actingAs($teacherA)->get("http://{$hostA}".route('app.academic.sessions.create', absolute: false))->assertForbidden();
    test()->withSession($authSession)->actingAs($teacherA)->get("http://{$hostA}".route('app.academic.sessions.edit', $sessionA, absolute: false))->assertForbidden();
    test()->withSession($authSession)->actingAs($teacherA)->get("http://{$hostA}".route('app.academic.sessions.activate', $sessionA, absolute: false))->assertForbidden();
    test()->withSession($authSession)->actingAs($teacherA)->post("http://{$hostA}".route('app.academic.subjects.store', absolute: false), [])->assertForbidden();
    test()->withSession($authSession)->actingAs($teacherA)->post("http://{$hostA}".route('app.academic.education_levels.store', absolute: false), [])->assertForbidden();
    test()->withSession($authSession)->actingAs($teacherA)->post("http://{$hostA}".route('app.academic.study_groups.store', absolute: false), [])->assertForbidden();

    // Cross-tenant ULIDs return 404
    test()->withSession($authSession)->actingAs($ownerA)->get("http://{$hostA}".route('app.academic.sessions.edit', $sessionB, absolute: false))->assertNotFound();
    test()->withSession($authSession)->actingAs($ownerA)->get("http://{$hostA}".route('app.academic.sessions.activate', $sessionB, absolute: false))->assertNotFound();
    test()->withSession($authSession)->actingAs($ownerA)->post("http://{$hostA}".route('app.academic.education_levels.deactivate', $levelB, absolute: false))->assertNotFound();
    test()->withSession($authSession)->actingAs($ownerA)->delete("http://{$hostA}".route('app.academic.study_groups.destroy', $groupB, absolute: false))->assertNotFound();
    test()->withSession($authSession)->actingAs($ownerA)->post("http://{$hostA}".route('app.academic.subjects.deactivate', $subjectB, absolute: false))->assertNotFound();

    // Store subject via HTTP and verify audit + validation 422
    test()->withSession($authSession)
        ->actingAs($ownerA)
        ->post("http://{$hostA}".route('app.academic.subjects.store', absolute: false), [
            'institution_uuid' => $fixture->tenantA['institution']->uuid,
            'code' => 'ROBOT',
            'name' => 'Robotics',
            'name_ur' => 'روبوٹکس',
            'type' => 'theory_practical',
            'components_input' => 'TH:60,PR:40',
            'is_board_subject' => '0',
        ])
        ->assertRedirect();

    inTenant($fixture->orgA, static function () use ($fixture): void {
        $created = Subject::query()
            ->where('institution_id', $fixture->tenantA['institution']->id)
            ->where('code', 'ROBOT')
            ->firstOrFail();
        assertAudited('academic.subject.created', $created);
    });

    // Validation failure (422 JSON / redirect error)
    test()->withSession($authSession)
        ->actingAs($ownerA)
        ->postJson("http://{$hostA}".route('app.academic.sessions.store', absolute: false), [])
        ->assertUnprocessable();

    // Academic settings screen editable
    expect(Route::has('app.settings.settings.edit'))->toBeTrue();
    test()->withSession($authSession)
        ->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.settings.settings.edit', ['category' => 'academic'], false))
        ->assertSuccessful()
        ->assertSee('academic.session_defaults');
});
