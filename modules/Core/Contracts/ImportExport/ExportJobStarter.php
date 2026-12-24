<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\ImportExport;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Data\ImportExport\QueuedExportRef;

interface ExportJobStarter
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function queue(
        Authenticatable $actor,
        string $exportType,
        string $format,
        array $filters = [],
        string $locale = 'en',
    ): QueuedExportRef;
}
