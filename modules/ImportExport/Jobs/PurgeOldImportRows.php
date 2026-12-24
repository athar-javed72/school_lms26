<?php

declare(strict_types=1);

namespace Modules\ImportExport\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Core\Tenancy\Tenancy;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;

final class PurgeOldImportRows implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $organizationId,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $previous = Tenancy::current()->snapshot();
        Tenancy::actAs($this->organizationId);

        try {
            $retentionDays = (int) config('import_export.import_rows_retention_days', 90);
            $cutoff = now('UTC')->subDays($retentionDays);

            $jobIds = ImportJob::query()
                ->whereIn('status', [
                    ImportJobStatus::Completed,
                    ImportJobStatus::CompletedWithErrors,
                    ImportJobStatus::Failed,
                    ImportJobStatus::Cancelled,
                    ImportJobStatus::Undone,
                ])
                ->whereNotNull('finished_at')
                ->where('finished_at', '<=', $cutoff)
                ->pluck('id');

            if ($jobIds->isEmpty()) {
                return;
            }

            ImportJobRow::query()
                ->whereIn('import_job_id', $jobIds)
                ->delete();
        } finally {
            Tenancy::current()->restore($previous);
            Tenancy::syncLaravelContext(Tenancy::current());
        }
    }
}
