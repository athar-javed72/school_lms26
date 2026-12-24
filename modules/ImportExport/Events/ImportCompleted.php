<?php

declare(strict_types=1);

namespace Modules\ImportExport\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Route;
use Modules\ImportExport\Enums\ImportJobStatus;

final class ImportCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $importJobId,
        public readonly string $importJobUuid,
        public readonly string $importType,
        public readonly ImportJobStatus $status,
        public readonly int $userId,
        public readonly int $importedRows,
        public readonly int $errorRows,
    ) {}

    /**
     * @return array<string, string|int|null>
     */
    public function notificationPayload(): array
    {
        return [
            'import_type' => $this->importType,
            'status' => $this->status->value,
            'imported_rows' => $this->importedRows,
            'error_rows' => $this->errorRows,
            'url' => Route::has('app.import_export.import_jobs.show')
                ? route('app.import_export.import_jobs.show', ['import_job' => $this->importJobUuid], false)
                : null,
        ];
    }

    /**
     * @return array{type: string, id: int}
     */
    public function notificationSource(): array
    {
        return ['type' => 'import_job', 'id' => $this->importJobId];
    }
}
