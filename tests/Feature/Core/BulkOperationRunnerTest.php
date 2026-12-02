<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Events\BulkOperationCompleted;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('tracks bulk operation progress, result file, and completed_with_errors status', function (): void {
    Event::fake([BulkOperationCompleted::class]);
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture, $user): void {
        $runner = app(BulkOperationRunner::class);

        $operation = $runner->start(
            operationType: 'voucher_generation',
            userId: $user->id,
            totalItems: 100,
            jobs: [],
            parameters: ['month' => '2026-12'],
            branchId: $fixture->tenantA['branch1']->id,
        );

        expect($operation->status)->toBe(BulkOperationStatus::Completed)
            ->and($operation->total_items)->toBe(100);

        $runner->recordChunkProgress($operation, 50, 0, ['chunks' => 1]);
        $runner->recordChunkProgress($operation, 50, 3, ['chunks' => 2]);

        $resultFile = StoredFile::factory()->create();
        $final = $runner->markFinished($operation, ['errors' => 3], $resultFile);

        expect($final->processed_items)->toBe(100)
            ->and($final->failed_items)->toBe(3)
            ->and($final->result_file_id)->toBe($resultFile->id)
            ->and($final->status)->toBe(BulkOperationStatus::CompletedWithErrors)
            ->and($final->summary)->toBe(['chunks' => 2, 'errors' => 3]);

        Event::assertDispatched(BulkOperationCompleted::class);
    });
});
