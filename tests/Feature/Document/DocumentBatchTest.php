<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\BulkOperation;
use Modules\Document\Actions\RenderDocumentBatch;
use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Support\PdfPageCounter;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestDocumentType;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('private');
    RegistersTestDocumentType::register();
});

it('renders 120 subjects in 3 chunk conversions and merges them into one 120-page PDF with retention metadata', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    $subjects = [];
    for ($i = 1; $i <= 120; $i++) {
        $subjects[] = [
            'label' => "student-{$i}",
            'subject' => [
                'holder_name' => "Student {$i}",
                'holder_name_ur' => "طالب علم {$i}",
                'class_name' => '9-A',
            ],
        ];
    }

    /** @var BulkOperation $operation */
    $operation = inBranch($org, $branch, static fn (): BulkOperation => app(RenderDocumentBatch::class)->execute(
        documentTypeKey: 'test_printable_slip',
        subjects: $subjects,
        actor: $actor,
        batchScope: 'class-9a',
        branchId: $branch->id,
    ));

    $operation->refresh();

    /** @var FakePdfRenderer $fake */
    $fake = app(PdfRenderer::class);
    $mergedBytes = inBranch($org, $branch, static fn (): string => app(DocumentPdfStorage::class)->readBytes($operation->resultFile));

    expect($operation->status)->toBe(BulkOperationStatus::Completed)
        ->and($operation->total_items)->toBe(120)
        ->and($operation->processed_items)->toBe(120)
        ->and($operation->failed_items)->toBe(0)
        ->and($operation->result_file_id)->not->toBeNull()
        ->and($operation->summary['chunk_count'])->toBe(3)
        ->and($operation->summary['fallback_chunk_count'])->toBe(0)
        ->and($operation->summary['chunks'])->toHaveCount(3)
        ->and($operation->summary['prerendered'])->toBeTrue()
        ->and($operation->summary['retention_months'])->toBe(13)
        ->and($operation->summary['retain_until'])->toBeString()
        ->and($operation->summary['timings'])->toHaveKeys(['provide_ms', 'compose_ms', 'render_ms', 'merge_ms', 'wall_ms'])
        ->and(Cache::has(RenderDocumentBatch::contextCacheKey($org->id, (int) $operation->id)))->toBeFalse()
        ->and($fake->renderCount())->toBe(3)
        ->and($fake->mergeCount())->toBe(1)
        ->and(PdfPageCounter::count($mergedBytes))->toBe(120);

    foreach ($fake->recordedRenders() as $render) {
        expect($render['options']->footerHtml)->toBeNull()
            ->and($render['html'])->toContain('doc-chunk-section')
            ->and($render['html'])->not->toContain('overflow:hidden')
            ->and($render['html'])->not->toContain('overflow: hidden');
    }
});

it('falls back to the per-document path only for a chunk whose rendered page count differs from subject count', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    /** @var FakePdfRenderer $fake */
    $fake = app(PdfRenderer::class);
    $fake->setRenderHandler(static function (string $html, PdfOptions $options): ?string {
        if (str_contains($html, 'data-doc-chunk-item') && str_contains($html, 'Overflowing Student')) {
            return FakePdfRenderer::stubPdf(51);
        }

        if (! str_contains($html, 'data-doc-chunk-item')) {
            return FakePdfRenderer::stubPdf(str_contains($html, 'Overflowing Student') ? 2 : 1);
        }

        return null;
    });

    $subjects = [];
    for ($i = 1; $i <= 120; $i++) {
        $subjects[] = [
            'label' => "student-{$i}",
            'subject' => [
                'holder_name' => $i === 55 ? 'Overflowing Student' : "Student {$i}",
                'class_name' => '9-A',
            ],
        ];
    }

    /** @var BulkOperation $operation */
    $operation = inBranch($org, $branch, static fn (): BulkOperation => app(RenderDocumentBatch::class)->execute(
        documentTypeKey: 'test_printable_slip',
        subjects: $subjects,
        actor: $actor,
        batchScope: 'class-9-overflow',
        branchId: $branch->id,
    ));

    $operation->refresh();
    $chunks = $operation->summary['chunks'] ?? [];
    $mergedBytes = inBranch($org, $branch, static fn (): string => app(DocumentPdfStorage::class)->readBytes($operation->resultFile));

    expect($operation->status)->toBe(BulkOperationStatus::Completed)
        ->and($operation->summary['fallback_chunk_count'])->toBe(1)
        ->and($chunks[0]['used_per_document_fallback'])->toBeFalse()
        ->and($chunks[1]['used_per_document_fallback'])->toBeTrue()
        ->and($chunks[2]['used_per_document_fallback'])->toBeFalse()
        ->and($fake->renderCount())->toBe(53) // 1 chunk0 + 1 chunk1 attempt + 50 chunk1 per-doc + 1 chunk2
        ->and($fake->mergeCount())->toBe(2)   // 1 chunk1 fallback merge + 1 final batch merge
        ->and(PdfPageCounter::count($mergedBytes))->toBe(121);
});

it('reports completed_with_errors and lists failed subjects when items fail during compose', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    $subjects = [];
    for ($i = 1; $i <= 120; $i++) {
        $subjects[] = [
            'label' => "student-{$i}",
            'subject' => [
                'holder_name' => "Student {$i}",
                'should_fail' => in_array($i, [55, 112], true),
            ],
        ];
    }

    /** @var BulkOperation $operation */
    $operation = inBranch($org, $branch, static fn (): BulkOperation => app(RenderDocumentBatch::class)->execute(
        documentTypeKey: 'test_printable_slip',
        subjects: $subjects,
        actor: $actor,
        batchScope: 'class-9b',
        branchId: $branch->id,
    ));

    $operation->refresh();

    /** @var FakePdfRenderer $fake */
    $fake = app(PdfRenderer::class);
    $failedLabels = array_column($operation->summary['failed_subjects'] ?? [], 'subject');
    $mergedBytes = inBranch($org, $branch, static fn (): string => app(DocumentPdfStorage::class)->readBytes($operation->resultFile));

    expect($operation->status)->toBe(BulkOperationStatus::CompletedWithErrors)
        ->and($operation->total_items)->toBe(120)
        ->and($operation->processed_items)->toBe(120)
        ->and($operation->failed_items)->toBe(2)
        ->and($operation->result_file_id)->not->toBeNull()
        ->and($operation->summary['fallback_chunk_count'])->toBe(0)
        ->and($fake->renderCount())->toBe(3)
        ->and($fake->mergeCount())->toBe(1)
        ->and(PdfPageCounter::count($mergedBytes))->toBe(118)
        ->and($failedLabels)->toContain('student-55')
        ->and($failedLabels)->toContain('student-112');
});

it('falls back and reports the failing subject when a chunk render request throws', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    /** @var FakePdfRenderer $fake */
    $fake = app(PdfRenderer::class);
    $fake->setRenderHandler(static function (string $html, PdfOptions $options): ?string {
        if (str_contains($html, 'Broken Render Student')) {
            throw new RuntimeException('Simulated renderer crash');
        }

        return null;
    });

    $subjects = [];
    for ($i = 1; $i <= 120; $i++) {
        $subjects[] = [
            'label' => "student-{$i}",
            'subject' => [
                'holder_name' => $i === 55 ? 'Broken Render Student' : "Student {$i}",
            ],
        ];
    }

    /** @var BulkOperation $operation */
    $operation = inBranch($org, $branch, static fn (): BulkOperation => app(RenderDocumentBatch::class)->execute(
        documentTypeKey: 'test_printable_slip',
        subjects: $subjects,
        actor: $actor,
        batchScope: 'class-9c',
        branchId: $branch->id,
    ));

    $operation->refresh();
    $failedLabels = array_column($operation->summary['failed_subjects'] ?? [], 'subject');

    expect($operation->status)->toBe(BulkOperationStatus::CompletedWithErrors)
        ->and($operation->total_items)->toBe(120)
        ->and($operation->processed_items)->toBe(120)
        ->and($operation->failed_items)->toBe(1)
        ->and($operation->result_file_id)->not->toBeNull()
        ->and($operation->summary['fallback_chunk_count'])->toBe(1)
        ->and($failedLabels)->toBe(['student-55']);
});

it('rejects issuable document types in RenderDocumentBatch::execute with translated error', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    inBranch($org, $branch, static function () use ($actor): void {
        app()->setLocale('en');
        try {
            app(RenderDocumentBatch::class)->execute(
                documentTypeKey: 'test_certificate',
                subjects: [['label' => 's1', 'subject' => ['holder_name' => 'Test']]],
                actor: $actor,
            );
            test()->fail('Expected DomainRuleViolation for issuable type.');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('document.type_is_issuable')
                ->and($e->getMessage())->toBe(__('document::errors.type_is_issuable', ['type' => 'test_certificate']));
        }

        app()->setLocale('ur');
        try {
            app(RenderDocumentBatch::class)->execute(
                documentTypeKey: 'test_certificate',
                subjects: [],
                actor: $actor,
            );
            test()->fail('Expected DomainRuleViolation for issuable type in Urdu.');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('document.type_is_issuable')
                ->and($e->getMessage())->toBe(__('document::errors.type_is_issuable', ['type' => 'test_certificate']));
        }

        app()->setLocale('en');
        expect(BulkOperation::query()->count())->toBe(0);
    });
});

it('purges expired pre-rendered batch PDFs without removing the bulk operation history', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('org_owner', $org, $branch);

    /** @var BulkOperation $operation */
    $operation = inBranch($org, $branch, static fn (): BulkOperation => app(RenderDocumentBatch::class)->execute(
        documentTypeKey: 'test_printable_slip',
        subjects: [['label' => 's1', 'subject' => ['holder_name' => 'Test']]],
        actor: $actor,
        retentionMonths: 1,
    ));

    $operation->refresh();
    $file = $operation->resultFile;
    expect($file)->not->toBeNull()
        ->and(Storage::disk($file->disk)->exists($file->path))->toBeTrue();

    $params = $operation->parameters;
    $params['retain_until'] = now('UTC')->subDay()->toIso8601String();
    $operation->parameters = $params;
    $operation->save();

    $this->artisan('document:purge-prerendered', ['--organization' => (string) $org->id])
        ->assertExitCode(0);

    $operation->refresh();
    expect($operation->result_file_id)->toBeNull()
        ->and($operation->summary['prerender_purged_at'] ?? null)->not->toBeNull()
        ->and(Storage::disk($file->disk)->exists($file->path))->toBeFalse();
});
