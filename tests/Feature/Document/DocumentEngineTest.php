<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\StoredFile;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RenderDocument;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Actions\SaveDocumentTemplate;
use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Events\DocumentIssued;
use Modules\Document\Events\DocumentReissued;
use Modules\Document\Events\DocumentRevoked;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;
use Modules\Settings\Models\Setting;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestDocumentType;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('private');
    RegistersTestDocumentType::register();
});

it('registers document types and rejects invalid registrations', function (): void {
    $registry = app(DocumentTypeRegistry::class);

    expect($registry->has('test_certificate'))->toBeTrue()
        ->and($registry->has('test_printable_slip'))->toBeTrue()
        ->and(array_keys($registry->issuable()))->toContain('test_certificate')
        ->and(array_keys($registry->issuable()))->not->toContain('test_printable_slip');

    expect(static fn () => $registry->get('nonexistent_type'))
        ->toThrow(DomainRuleViolation::class);
});

it('composes branding, logo, tenant accent colour, and locale modes in DocumentComposer', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $institution = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];

    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    inBranch($org, $branch, function () use ($actor, $institution): void {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('private')->put('logos/test-logo.png', $pngBytes);

        $logo = StoredFile::factory()->create([
            'path' => 'logos/test-logo.png',
            'mime_type' => 'image/png',
            'original_name' => 'logo.png',
            'size_bytes' => strlen($pngBytes),
        ]);

        $institution->forceFill([
            'name' => 'Greenfield Academy',
            'name_ur' => 'گرین فیلڈ اکیڈمی',
            'logo_file_id' => $logo->id,
        ])->save();

        Setting::query()->create([
            'scope_type' => 'organization',
            'scope_id' => $institution->organization_id,
            'setting_key' => 'branding.brand_color',
            'value' => '#7A1F2B',
            'updated_by' => $actor->id,
        ]);

        $template = app(SaveDocumentTemplate::class)->execute(
            documentTypeKey: 'test_certificate',
            attributes: [
                'institution_id' => $institution->id,
                'name' => 'Merit Bilingual',
                'locale_mode' => 'bilingual',
                'paper_size' => 'a4',
                'orientation' => 'portrait',
                'is_default' => true,
                'options' => [
                    'header' => [
                        'show_logo' => true,
                        'show_address' => true,
                        'show_phone' => true,
                        'use_brand_color' => true,
                        'subtitle_en' => 'Excellence Campus',
                        'subtitle_ur' => 'کیمپس امتیاز',
                    ],
                    'footer' => [
                        'show_printed_by' => true,
                        'show_printed_at' => true,
                        'show_qr' => true,
                    ],
                    'signatures' => [
                        ['label_en' => 'Principal', 'label_ur' => 'پرنسپل'],
                    ],
                ],
            ],
            actor: $actor,
        );

        $composer = app(DocumentComposer::class);
        $type = app(DocumentTypeRegistry::class)->get('test_certificate');

        $bilingual = $composer->composeSample($type, $template, DocumentLocaleMode::Bilingual);
        $english = $composer->composeSample($type, $template, DocumentLocaleMode::En);
        $urdu = $composer->composeSample($type, $template, DocumentLocaleMode::Ur);

        expect($bilingual->html)->toContain('Greenfield Academy')
            ->toContain('گرین فیلڈ اکیڈمی')
            ->toContain('data:image/png;base64,')
            ->toContain('background-color: #7A1F2B')
            ->toContain('Certificate of Merit')
            ->toContain('سند امتیاز')
            ->toContain('data:image/svg+xml;base64,')
            ->toContain('SMPL23456789')
            ->and($bilingual->pdfOptions->footerHtml)->toContain('pageNumber')
            ->and($bilingual->pdfOptions->footerHtml)->toContain('totalPages')
            ->and($bilingual->pdfOptions->footerHtml)->toContain('<bdi dir="ltr"')
            ->and($bilingual->html)->not->toContain('Printed by:')
            ->and($bilingual->html)->not->toContain('Printed at:')
            ->and($english->html)->toContain('Certificate of Merit')
            ->not->toContain('سند امتیاز')
            ->and($english->html)->not->toContain('Printed by:')
            ->and($english->html)->not->toContain('Printed at:')
            ->and($urdu->html)->toContain('سند امتیاز')
            ->not->toContain('Certificate of Merit')
            ->and($urdu->html)->toContain('24 دسمبر 2026')
            ->and($urdu->html)->toContain('<bdi dir="rtl" class="date-ur">')
            ->and($urdu->html)->not->toContain('پرنٹ کنندہ:')
            ->and($urdu->html)->not->toContain('وقتِ اشاعت:')
            ->and($urdu->pdfOptions->footerHtml)->toContain('dir="rtl" lang="ur"')
            ->and($urdu->pdfOptions->footerHtml)->toContain('<bdi dir="rtl" class="date-ur">')
            ->and($urdu->pdfOptions->footerHtml)->toContain('صفحہ <bdi dir="ltr" class="num"><span class="pageNumber"></span></bdi> از <bdi dir="ltr" class="num"><span class="totalPages"></span></bdi>')
            ->and($urdu->inlineFooterHtml)->toContain('صفحہ <bdi dir="ltr" class="num">1</bdi> از <bdi dir="ltr" class="num">1</bdi>');

        // Cached DocumentRenderContext composes documents with zero DB queries.
        $context = $composer->prepareContext(
            documentTypeKey: 'test_certificate',
            template: $template,
            localeMode: DocumentLocaleMode::Bilingual,
            printedByName: $actor->name,
            institutionId: $institution->id,
        );
        $sampleData = app(DocumentTypeRegistry::class)->resolveProvider($type)->sample();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $zeroQueryDoc = $composer->composeWithContext(
            context: $context,
            data: $sampleData,
            serialNo: 'TC-ZERO-2026-0001',
            verificationCode: 'ZERO23456789',
        );
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        expect($queries)->toHaveCount(0)
            ->and($zeroQueryDoc->html)->toContain('TC-ZERO-2026-0001')
            ->and($zeroQueryDoc->html)->toContain('ZERO23456789')
            ->and($zeroQueryDoc->html)->toContain('<bdi dir="ltr"');
    });
});

it('issues a serialized document per branch with globally unique code, frozen snapshot, and audit', function (): void {
    Event::fake([DocumentIssued::class]);

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    $actor = ActsAsRole::perform('principal', $org, $branch1);
    $subject = User::factory()->inOrganization($org)->create(['name' => 'Ayesha Original']);

    /** @var IssuedDocument $doc1 */
    $doc1 = inBranch($org, $branch1, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subject,
        actor: $actor,
        branchId: $branch1->id,
    ));

    /** @var IssuedDocument $doc2 */
    $doc2 = inBranch($org, $branch2, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subject,
        actor: $actor,
        branchId: $branch2->id,
    ));

    expect($doc1->serial_no)->toContain($branch1->code)
        ->and($doc1->serial_no)->toEndWith('0001')
        ->and($doc2->serial_no)->toContain($branch2->code)
        ->and($doc2->serial_no)->toEndWith('0001')
        ->and($doc1->verification_code)->toHaveLength(12)
        ->and($doc2->verification_code)->toHaveLength(12)
        ->and($doc1->verification_code)->not->toBe($doc2->verification_code)
        ->and($doc1->status)->toBe(IssuedDocumentStatus::Issued)
        ->and($doc1->content_snapshot['holder_name'])->toBe('Ayesha Original');

    assertAudited('document.issued.created', $doc1);
    Event::assertDispatched(DocumentIssued::class);

    // Changing subject later does NOT alter snapshot or reprint output (BR-DOC-01).
    inTenant($org, static function () use ($subject, $doc1, $actor): void {
        $subject->forceFill(['name' => 'Ayesha Changed Name'])->save();

        $composed = app(DocumentComposer::class)->composeFromIssued($doc1);
        expect($composed->html)->toContain('Ayesha Original')
            ->not->toContain('Ayesha Changed Name');

        $reprintedBytes = app(RenderDocument::class)->reprint($doc1, $actor);
        expect(str_starts_with($reprintedBytes, '%PDF-'))->toBeTrue();

        $doc1->refresh();
        expect($doc1->reprint_count)->toBe(1);
        assertAudited('document.issued.reprinted', $doc1);
    });

    // Direct mutation of snapshot or deletion is blocked.
    inBranch($org, $branch1, static function () use ($doc1): void {
        expect(static function () use ($doc1): void {
            $doc1->content_snapshot = ['holder_name' => 'Tampered'];
            $doc1->save();
        })->toThrow(DomainRuleViolation::class);

        expect(static fn () => $doc1->delete())
            ->toThrow(DomainRuleViolation::class);
    });

    // Printable-only types cannot be issued with serial numbers.
    inBranch($org, $branch1, static function () use ($subject, $actor): void {
        expect(static fn () => app(IssueDocument::class)->execute(
            documentTypeKey: 'test_printable_slip',
            subject: $subject,
            actor: $actor,
        ))->toThrow(DomainRuleViolation::class);
    });
});

it('reissues with new serial and supersedes the old record, and revokes with reason', function (): void {
    Event::fake([DocumentReissued::class, DocumentRevoked::class]);

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $principal = ActsAsRole::perform('principal', $org, $branch);
    $subject = User::factory()->inOrganization($org)->create(['name' => 'Bilal Tariq']);

    /** @var IssuedDocument $original */
    $original = inBranch($org, $branch, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subject,
        actor: $principal,
        branchId: $branch->id,
    ));

    // Short reason rejected for both reissue and revoke.
    inBranch($org, $branch, static function () use ($original, $principal): void {
        expect(static fn () => app(ReissueDocument::class)->execute($original, $principal, 'short'))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => app(RevokeDocument::class)->execute($original, $principal, 'short'))
            ->toThrow(DomainRuleViolation::class);
    });

    // Change subject before reissue; replacement MUST keep frozen snapshot (BR-DOC-01).
    inTenant($org, static function () use ($subject): void {
        $subject->forceFill(['name' => 'Bilal Renamed'])->save();
    });

    /** @var IssuedDocument $replacement */
    $replacement = inBranch($org, $branch, static fn (): IssuedDocument => app(ReissueDocument::class)->execute(
        existing: $original,
        actor: $principal,
        reason: 'Original certificate damaged during delivery.',
    ));

    $original->refresh();

    expect($original->status)->toBe(IssuedDocumentStatus::Superseded)
        ->and($original->superseded_by_id)->toBe($replacement->id)
        ->and($original->reprint_count)->toBe(1)
        ->and($replacement->status)->toBe(IssuedDocumentStatus::Issued)
        ->and($replacement->serial_no)->not->toBe($original->serial_no)
        ->and($replacement->verification_code)->not->toBe($original->verification_code)
        ->and($replacement->content_snapshot['holder_name'])->toBe('Bilal Tariq');

    assertAudited('document.issued.reissued', $original);
    Event::assertDispatched(DocumentReissued::class);

    // Revoke replacement.
    $revoked = inBranch($org, $branch, static fn (): IssuedDocument => app(RevokeDocument::class)->execute(
        document: $replacement,
        actor: $principal,
        reason: 'Certificate issued in error to wrong student.',
    ));

    expect($revoked->status)->toBe(IssuedDocumentStatus::Revoked)
        ->and($revoked->revoked_at)->not->toBeNull()
        ->and($revoked->revoked_reason)->toBe('Certificate issued in error to wrong student.')
        ->and($revoked->status->isVerifiable())->toBeFalse();

    assertAudited('document.issued.revoked', $revoked);
    Event::assertDispatched(DocumentRevoked::class);

    // Cannot reissue or revoke non-active document.
    inBranch($org, $branch, static function () use ($original, $revoked, $principal): void {
        expect(static fn () => app(ReissueDocument::class)->execute($original, $principal, 'Valid long reason text.'))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => app(RevokeDocument::class)->execute($revoked, $principal, 'Valid long reason text.'))
            ->toThrow(DomainRuleViolation::class);
    });
});

it('renders a printable-only document without issuing a serial record', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    inBranch($org, $branch, static function () use ($actor): void {
        $result = app(RenderDocument::class)->execute(
            documentTypeKey: 'test_printable_slip',
            subject: ['holder_name' => 'Printable Holder'],
            store: true,
            actor: $actor,
        );

        expect(str_starts_with($result['bytes'], '%PDF-'))->toBeTrue()
            ->and($result['stored_file'])->not->toBeNull()
            ->and(IssuedDocument::query()->count())->toBe(0);

        /** @var FakePdfRenderer $fake */
        $fake = app(PdfRenderer::class);
        expect($fake->renderCount())->toBe(1);
    });
});

it('rejects issuable types in RenderDocument::execute with translated error while leaving previewSample working', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    inBranch($org, $branch, static function () use ($actor): void {
        app()->setLocale('en');
        try {
            app(RenderDocument::class)->execute(
                documentTypeKey: 'test_certificate',
                subject: ['holder_name' => 'Should Reject'],
                actor: $actor,
            );
            test()->fail('Expected DomainRuleViolation for issuable type.');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('document.type_is_issuable')
                ->and($e->getMessage())->toBe(__('document::errors.type_is_issuable', ['type' => 'test_certificate']));
        }

        app()->setLocale('ur');
        try {
            app(RenderDocument::class)->execute(
                documentTypeKey: 'test_certificate',
                subject: ['holder_name' => 'Should Reject Urdu'],
                actor: $actor,
            );
            test()->fail('Expected DomainRuleViolation for issuable type in Urdu.');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('document.type_is_issuable')
                ->and($e->getMessage())->toBe(__('document::errors.type_is_issuable', ['type' => 'test_certificate']));
        }

        app()->setLocale('en');
        expect(IssuedDocument::query()->count())->toBe(0);

        $previewBytes = app(RenderDocument::class)->previewSample('test_certificate');
        expect(str_starts_with($previewBytes, '%PDF-'))->toBeTrue();
    });
});
