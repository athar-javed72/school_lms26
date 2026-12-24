<?php

declare(strict_types=1);

namespace Modules\ImportExport\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Services\ImportRegistry;
use Modules\ImportExport\Services\ImportValidator;

final class ValidateImportFile implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $importJobId,
    ) {
        $this->onQueue('imports');
        $this->captureTenantContext();
    }

    public function handle(ImportRegistry $registry, ImportValidator $validator): void
    {
        $job = ImportJob::query()->with('storedFile')->find($this->importJobId);
        if (! $job instanceof ImportJob) {
            return;
        }

        $definition = $registry->get($job->import_type);
        $validator->validate($job, $definition);
    }
}
