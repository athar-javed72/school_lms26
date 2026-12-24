<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportMapping;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('serves import-export screens with 200, denies unauthorized users with 403, isolates tenants with 404, and audits changes', function (): void {
    Storage::fake('private');

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    ActsAsRole::ensureTenantRbacReady($fixture->orgB);

    $hostA = $fixture->tenantA['domain']->domain;

    $ownerA = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']));
    $teacherA = inTenant($fixture->orgA, fn () => actingAsRole('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1']));
    $ownerB = inTenant($fixture->orgB, fn () => actingAsRole('org_owner', $fixture->orgB, $fixture->tenantB['branch1']));

    $mappingB = inTenant($fixture->orgB, fn () => ImportMapping::factory()->create(['import_type' => 'users', 'name' => 'Tenant B Preset']));
    $jobB = inTenant($fixture->orgB, fn () => ImportJob::factory()->create(['user_id' => $ownerB->id]));
    $exportB = inTenant($fixture->orgB, fn () => ExportJob::factory()->create(['user_id' => $ownerB->id]));

    $session = ['auth.two_factor_confirmed' => true];

    // SCR-IMX-001 History
    $this->withSession($session)->actingAs($ownerA)->get("http://{$hostA}".route('app.import_export.import_jobs.index', [], false))->assertOk();
    $this->withSession($session)->actingAs($teacherA)->get("http://{$hostA}".route('app.import_export.import_jobs.index', [], false))->assertForbidden();

    // SCR-IAM-017 / SCR-IMX-002 New import wizard + template download
    $this->withSession($session)->actingAs($ownerA)->get("http://{$hostA}".route('app.import_export.import_jobs.create', ['type' => 'users'], false))->assertOk();
    $this->withSession($session)->actingAs($teacherA)->get("http://{$hostA}".route('app.import_export.import_jobs.create', ['type' => 'users'], false))->assertForbidden();
    $this->withSession($session)->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.import_export.templates.download', ['type' => 'users', 'locale' => 'ur'], false))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // SCR-IAM-012 users index links to SCR-IAM-017
    $this->withSession($session)->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.identity.users.index', [], false))
        ->assertOk()
        ->assertSee(route('app.import_export.import_jobs.create', ['type' => 'users'], false), false);

    // Upload CSV -> map -> validate (saving mapping) -> preview -> commit
    $csv = "name,email,role_slug\nWizard User,wiz@school.test,subject_teacher\n";
    $upload = UploadedFile::fake()->createWithContent('wizard.csv', $csv);

    $uploadResp = $this->withSession($session)->actingAs($ownerA)
        ->post("http://{$hostA}".route('app.import_export.import_jobs.store', [], false), [
            'import_type' => 'users',
            'file' => $upload,
        ])
        ->assertRedirect();

    $jobA = inTenant($fixture->orgA, fn () => ImportJob::query()->latest('id')->firstOrFail());
    expect($uploadResp->headers->get('Location'))->toContain($jobA->uuid);

    $this->withSession($session)->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.import_export.import_jobs.map', $jobA, false))
        ->assertOk()
        ->assertSee('Wizard User');

    $this->withSession($session)->actingAs($ownerA)
        ->post("http://{$hostA}".route('app.import_export.import_jobs.validate', $jobA, false), [
            'mapping' => ['name' => 'name', 'email' => 'email', 'role_slug' => 'role_slug'],
            'date_format' => 'Y-m-d',
            'save_mapping_name' => 'Staff CSV Preset',
        ])
        ->assertRedirect(route('app.import_export.import_jobs.preview', $jobA, false));

    $this->withSession($session)->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.import_export.import_jobs.preview', $jobA, false))
        ->assertOk();

    $this->withSession($session)->actingAs($ownerA)
        ->post("http://{$hostA}".route('app.import_export.import_jobs.commit', $jobA, false))
        ->assertRedirect(route('app.import_export.import_jobs.show', $jobA, false));

    $this->withSession($session)->actingAs($ownerA)
        ->get("http://{$hostA}".route('app.import_export.import_jobs.show', $jobA, false))
        ->assertOk()
        ->assertSee('Rollback is not offered');

    // SCR-IMX-004 Saved mappings: list, rename, delete + audit
    $mappingA = inTenant($fixture->orgA, fn () => ImportMapping::query()->where('name', 'Staff CSV Preset')->firstOrFail());
    $this->withSession($session)->actingAs($ownerA)->get("http://{$hostA}".route('app.import_export.mappings.index', [], false))->assertOk()->assertSee('Staff CSV Preset');
    $this->withSession($session)->actingAs($ownerA)->put("http://{$hostA}".route('app.import_export.mappings.update', $mappingA, false), ['name' => 'Renamed Preset'])->assertRedirect();
    assertAudited('import_export.mapping.updated', $mappingA);

    $this->withSession($session)->actingAs($ownerA)->delete("http://{$hostA}".route('app.import_export.mappings.destroy', $mappingA, false))->assertRedirect();
    assertAudited('import_export.mapping.deleted', $mappingA);

    // SCR-IMX-005 Exports (baseline own) & SCR-AUD-005 Audit log export
    $this->withSession($session)->actingAs($teacherA)->get("http://{$hostA}".route('app.import_export.export_jobs.index', [], false))->assertOk();
    $this->withSession($session)->actingAs($teacherA)->get("http://{$hostA}".route('app.audit.logs.export.show', [], false))->assertForbidden();
    $this->withSession($session)->actingAs($ownerA)->get("http://{$hostA}".route('app.audit.logs.export.show', [], false))->assertOk();
    $this->withSession($session)->actingAs($ownerA)->post("http://{$hostA}".route('app.audit.logs.export', [], false), ['format' => 'xlsx', 'module' => 'settings'])->assertRedirect();
    assertAudited('import_export.export_job.queued');

    // Other tenant ULIDs must return 404
    $this->withSession($session)->actingAs($ownerA)->get("http://{$hostA}/app/import-export/import-jobs/{$jobB->uuid}")->assertNotFound();
    $this->withSession($session)->actingAs($ownerA)->put("http://{$hostA}/app/import-export/mappings/{$mappingB->uuid}", ['name' => 'Nope'])->assertNotFound();
    $this->withSession($session)->actingAs($ownerA)->get("http://{$hostA}/app/import-export/export-jobs/{$exportB->uuid}/download")->assertNotFound();
});
