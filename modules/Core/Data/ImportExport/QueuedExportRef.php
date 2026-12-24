<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class QueuedExportRef
{
    public function __construct(
        public int $id,
        public string $uuid,
        public string $exportType,
        public string $format,
        public string $status,
    ) {}
}
