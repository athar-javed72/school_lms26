<?php

declare(strict_types=1);

namespace Modules\Document\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\StoredFile;
use Modules\Document\Services\DocumentPdfStorage;

/**
 * Deletes expired pre-rendered batch PDFs for one organization (DEC-215).
 */
final class PurgeExpiredPrerenderedPdfs implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(
        public readonly int $organizationId,
    ) {
        $this->onQueue('documents');
        $this->captureTenantContext();
    }

    public function handle(DocumentPdfStorage $pdfStorage): void
    {
        $now = now('UTC');

        BulkOperation::query()
            ->where('operation_type', 'document_batch_render')
            ->whereNotNull('result_file_id')
            ->orderBy('id')
            ->chunkById(100, static function ($operations) use ($now, $pdfStorage): void {
                foreach ($operations as $operation) {
                    $params = $operation->parameters;
                    $retainUntilRaw = $params['retain_until'] ?? null;
                    if (! is_string($retainUntilRaw) || $retainUntilRaw === '') {
                        continue;
                    }

                    $retainUntil = CarbonImmutable::parse($retainUntilRaw);
                    if ($retainUntil->isFuture()) {
                        continue;
                    }

                    $fileId = $operation->result_file_id;
                    $file = $fileId !== null ? StoredFile::query()->find($fileId) : null;
                    if ($file !== null) {
                        $pdfStorage->deleteStoredFile($file);
                    }

                    $summary = is_array($operation->summary) ? $operation->summary : [];
                    $summary['prerender_purged_at'] = $now->toIso8601String();
                    $operation->result_file_id = null;
                    $operation->summary = $summary;
                    $operation->save();
                }
            });
    }
}
