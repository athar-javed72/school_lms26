<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Modules\Core\Contracts\ImportExport\ExportJobStarter;
use Modules\Core\Data\ImportExport\QueuedExportRef;
use Modules\Identity\Models\User;
use Modules\ImportExport\Actions\QueueExportJob;
use Modules\ImportExport\Enums\ExportFormat;

final class ExportJobStarterService implements ExportJobStarter
{
    public function __construct(
        private readonly QueueExportJob $queueExportJob,
    ) {}

    public function queue(
        Authenticatable $actor,
        string $exportType,
        string $format,
        array $filters = [],
        string $locale = 'en',
    ): QueuedExportRef {
        if (! $actor instanceof User) {
            throw new InvalidArgumentException('Export requester must be an application User.');
        }

        $exportFormat = ExportFormat::tryFrom(strtolower($format)) ?? ExportFormat::Xlsx;
        $job = $this->queueExportJob->execute($actor, $exportType, $exportFormat, $filters, $locale);

        return new QueuedExportRef(
            id: (int) $job->id,
            uuid: $job->uuid,
            exportType: $job->export_type,
            format: $job->format->value,
            status: $job->status->value,
        );
    }
}
