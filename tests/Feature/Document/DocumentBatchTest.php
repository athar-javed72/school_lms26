<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Models\BulkOperation;
use Modules\Document\Actions\RenderDocumentBatch;
use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestDocumentType;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('private');
    RegistersTestDocumentType::register();
});

it('renders 120 subjects into 3 chunks and merges them into one pre-rendered PDF with retention metadata', function (): void {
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

    expect($operation->status)->toBe(BulkOperationStatus::Completed)
        ->and($operation->total_items)->toBe(120)
        ->and($operation->processed_items)->toBe(120)
        ->and($operation->failed_items)->toBe(0)
        ->and($operation->result_file_id)->not->toBeNull()
        ->and($operation->summary['chunk_count'])->toBe(3)
        ->and($operation->summary['chunks'])->toHaveCount(3)
        ->and($operation->summary['prerendered'])->toBeTrue()
        ->and($operation->summary['retention_months'])->toBe(13)
        ->and($operation->summary['retain_until'])->toBeString()
        ->and($operation->summary['timings'])->toHaveKeys(['provide_ms', 'compose_ms', 'render_ms', 'merge_ms', 'wall_ms'])
        ->and(Cache::has(RenderDocumentBatch::contextCacheKey($org->id, (int) $operation->id)))->toBeFalse()
        ->and($fake->renderCount())->toBe(120)
        ->and($fake->mergeCount())->toBe(4); // 3 chunk merges + 1 final batch merge
});

it('reports completed_with_errors and lists failed subjects when items fail inside a chunk', function (): void {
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

    $failedLabels = array_column($operation->summary['failed_subjects'] ?? [], 'subject');

    expect($operation->status)->toBe(BulkOperationStatus::CompletedWithErrors)
        ->and($operation->total_items)->toBe(120)
        ->and($operation->processed_items)->toBe(120)
        ->and($operation->failed_items)->toBe(2)
        ->and($operation->result_file_id)->not->toBeNull()
        ->and($failedLabels)->toContain('student-55')
        ->and($failedLabels)->toContain('student-112');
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
