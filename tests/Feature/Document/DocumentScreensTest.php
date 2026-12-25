<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Models\User;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestDocumentType;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('private');
    RegistersTestDocumentType::register();
});

it('serves SCR-DOC-001/002/004/005 with 200, 403, 404 cross-tenant isolation, PNG-only signatures, and audit', function (): void {
    $fixture = TwoTenantFixture::create();
    $orgA = $fixture->orgA;
    $orgB = $fixture->orgB;
    $branchA = $fixture->tenantA['branch1'];
    $branchB = $fixture->tenantB['branch1'];

    $ownerA = ActsAsRole::perform('org_owner', $orgA, $branchA);
    $principalA = ActsAsRole::perform('principal', $orgA, $branchA);
    $teacherA = ActsAsRole::perform('subject_teacher', $orgA, $branchA);
    $ownerB = ActsAsRole::perform('org_owner', $orgB, $branchB);
    $subjectA = inTenant($orgA, static fn (): User => User::factory()->inOrganization($orgA)->create(['name' => 'Ayesha Khan']));

    $hostA = "http://{$orgA->slug}.".config('darsora.root_domain');
    $hostB = "http://{$orgB->slug}.".config('darsora.root_domain');

    // Unauthorized teacher gets 403.
    $this->actingAs($teacherA)
        ->get("{$hostA}/app/document/templates")
        ->assertForbidden();
    $this->actingAs($teacherA)
        ->get("{$hostA}/app/document/issued")
        ->assertForbidden();

    // Owner views SCR-DOC-001 and creates a template.
    $this->actingAs($ownerA)
        ->get("{$hostA}/app/document/templates")
        ->assertOk()
        ->assertSee('Test certificate');

    $this->actingAs($ownerA)
        ->post("{$hostA}/app/document/templates", [
            'document_type' => 'test_certificate',
            'name' => 'Primary Certificate',
            'locale_mode' => 'bilingual',
            'paper_size' => 'a4',
            'orientation' => 'portrait',
            'is_default' => 1,
        ])
        ->assertRedirect();

    $templateA = inTenant($orgA, static fn (): DocumentTemplate => DocumentTemplate::query()->firstOrFail());
    assertAudited('document.template.created', $templateA);

    // Owner views SCR-DOC-002 and previews PDF in English, Urdu, and Bilingual.
    $this->actingAs($ownerA)
        ->get("{$hostA}/app/document/templates/{$templateA->uuid}/edit")
        ->assertOk()
        ->assertSee('Primary Certificate');

    foreach (['en', 'ur', 'bilingual'] as $mode) {
        $this->actingAs($ownerA)
            ->get("{$hostA}/app/document/templates/{$templateA->uuid}/preview?locale_mode={$mode}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    // Rejects non-PNG signature uploads.
    $fakeJpg = UploadedFile::fake()->image('sig.jpg', 200, 80);
    $this->actingAs($ownerA)
        ->put("{$hostA}/app/document/templates/{$templateA->uuid}", [
            'name' => 'Primary Certificate',
            'locale_mode' => 'bilingual',
            'paper_size' => 'a4',
            'orientation' => 'portrait',
            'is_default' => 1,
            'signatures' => [['label_en' => 'Principal', 'label_ur' => 'پرنسپل']],
            'signature_files' => [$fakeJpg],
        ])
        ->assertSessionHasErrors('signature_files.0');

    // Accepts PNG signature upload privately.
    $png = UploadedFile::fake()->image('sig.png', 200, 80);
    $this->actingAs($ownerA)
        ->put("{$hostA}/app/document/templates/{$templateA->uuid}", [
            'name' => 'Primary Certificate v2',
            'locale_mode' => 'bilingual',
            'paper_size' => 'a4',
            'orientation' => 'portrait',
            'is_default' => 1,
            'signatures' => [['label_en' => 'Principal', 'label_ur' => 'پرنسپل']],
            'signature_files' => [$png],
        ])
        ->assertRedirect();

    $templateA->refresh();
    expect($templateA->version)->toBe(2)
        ->and($templateA->options['signatures'][0]['stored_file_uuid'])->toBeString();
    assertAudited('document.template.updated', $templateA);

    $sigUuid = $templateA->options['signatures'][0]['stored_file_uuid'];
    $this->actingAs($ownerA)
        ->get("{$hostA}/app/document/templates/{$templateA->uuid}/signature/{$sigUuid}")
        ->assertRedirect();

    // Cross-tenant access returns 404.
    $this->actingAs($ownerB)
        ->get("{$hostB}/app/document/templates/{$templateA->uuid}/edit")
        ->assertNotFound();

    // Issue document and verify SCR-DOC-004, show, signed download, SCR-DOC-005, reissue, revoke.
    /** @var IssuedDocument $issued */
    $issued = inBranch($orgA, $branchA, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subjectA,
        actor: $principalA,
        branchId: $branchA->id,
    ));

    // Register masks verification code.
    $this->actingAs($principalA)
        ->get("{$hostA}/app/document/issued")
        ->assertOk()
        ->assertSee($issued->serial_no)
        ->assertSee($issued->maskedVerificationCode())
        ->assertDontSee($issued->verification_code);

    // Detail shows full verification code.
    $this->actingAs($principalA)
        ->get("{$hostA}/app/document/issued/{$issued->uuid}")
        ->assertOk()
        ->assertSee($issued->verification_code);

    // Signed URL download checks signature + IssuedDocumentPolicy + subject policy.
    $downloadResp = $this->actingAs($principalA)
        ->get("{$hostA}/app/document/issued/{$issued->uuid}/download");
    $downloadResp->assertRedirect();
    $signedUrl = (string) $downloadResp->headers->get('Location');
    expect($signedUrl)->toContain('signature=');

    $signedResp = $this->actingAs($principalA)->get($signedUrl);
    $signedResp->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // Cross-tenant ULID returns 404.
    $this->actingAs($ownerB)
        ->get("{$hostB}/app/document/issued/{$issued->uuid}")
        ->assertNotFound();

    // Reprint from frozen snapshot increments reprint_count and streams PDF.
    $this->actingAs($principalA)
        ->post("{$hostA}/app/document/issued/{$issued->uuid}/reprint")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($issued->fresh()->reprint_count)->toBe(1);

    // SCR-DOC-005 manage screen.
    $this->actingAs($principalA)
        ->get("{$hostA}/app/document/issued/{$issued->uuid}/manage")
        ->assertOk()
        ->assertSee($issued->serial_no);

    // Reissue via HTTP.
    $this->actingAs($principalA)
        ->post("{$hostA}/app/document/issued/{$issued->uuid}/reissue", [
            'reason' => 'Replaced after printing smudge on original certificate.',
        ])
        ->assertRedirect();

    $issued->refresh();
    expect($issued->status)->toBe(IssuedDocumentStatus::Superseded);
    $replacement = $issued->supersededBy;
    expect($replacement)->not->toBeNull();

    // Revoke replacement via HTTP.
    $this->actingAs($ownerA)
        ->post("{$hostA}/app/document/issued/{$replacement->uuid}/revoke", [
            'reason' => 'Issued against incorrect academic record entry.',
        ])
        ->assertRedirect();

    $replacement->refresh();
    expect($replacement->status)->toBe(IssuedDocumentStatus::Revoked);
});

it('denies issued document PDF download when the actor cannot view the subject record', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $principal = ActsAsRole::perform('principal', $org, $branch);
    $subject = User::factory()->inOrganization($org)->create(['name' => 'Protected User']);

    // Admission officer holds document.issued.view but not identity.user.view.
    $admissionOfficer = ActsAsRole::perform('admission_officer', $org, $branch);

    /** @var IssuedDocument $issued */
    $issued = inBranch($org, $branch, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subject,
        actor: $principal,
        branchId: $branch->id,
    ));

    $host = "http://{$org->slug}.".config('darsora.root_domain');

    $this->actingAs($admissionOfficer)
        ->get("{$host}/app/document/issued/{$issued->uuid}/download")
        ->assertForbidden();
});

it('prevents deleting a template referenced by issued documents and allows deleting unused templates', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $owner = ActsAsRole::perform('org_owner', $org, $branch);
    $principal = ActsAsRole::perform('principal', $org, $branch);
    $subject = inTenant($org, static fn (): User => User::factory()->inOrganization($org)->create(['name' => 'Zainab Bibi']));
    $host = "http://{$org->slug}.".config('darsora.root_domain');

    $this->actingAs($owner)
        ->get("{$host}/app/document/templates/preview-type/test_certificate?locale_mode=bilingual")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($owner)
        ->get("{$host}/app/document/templates/preview-type/nonexistent")
        ->assertNotFound();

    $unused = inTenant($org, static fn (): DocumentTemplate => DocumentTemplate::factory()->create([
        'document_type' => 'test_certificate',
        'name' => 'Unused Template',
    ]));

    $this->actingAs($owner)
        ->delete("{$host}/app/document/templates/{$unused->uuid}")
        ->assertRedirect();

    expect(inTenant($org, static fn (): ?DocumentTemplate => DocumentTemplate::query()->find($unused->id)))->toBeNull();
    assertAudited('document.template.deleted', $unused);

    $issued = inBranch($org, $branch, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subject,
        actor: $principal,
        branchId: $branch->id,
    ));

    $usedTemplate = inTenant($org, static fn (): DocumentTemplate => DocumentTemplate::query()->findOrFail($issued->document_template_id));
    $this->actingAs($owner)
        ->delete("{$host}/app/document/templates/{$usedTemplate->uuid}")
        ->assertRedirect()
        ->assertSessionHas('error_code', 'document.template_in_use');
});
