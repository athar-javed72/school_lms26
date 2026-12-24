<?php

declare(strict_types=1);

namespace Modules\ImportExport\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Route;

final class ExportReady implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $exportJobId,
        public readonly string $exportJobUuid,
        public readonly string $exportType,
        public readonly int $userId,
        public readonly int $rowCount,
        public readonly string $format,
        public readonly string $expiresAtIso,
    ) {}

    /**
     * @return array<string, string|int|null>
     */
    public function notificationPayload(): array
    {
        return [
            'export_type' => $this->exportType,
            'row_count' => $this->rowCount,
            'format' => strtoupper($this->format),
            'expires_at' => $this->expiresAtIso,
            'url' => Route::has('app.import_export.export_jobs.index')
                ? route('app.import_export.export_jobs.index', [], false)
                : null,
        ];
    }

    /**
     * @return array{type: string, id: int}
     */
    public function notificationSource(): array
    {
        return ['type' => 'export_job', 'id' => $this->exportJobId];
    }
}
