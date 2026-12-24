<?php

declare(strict_types=1);

namespace Modules\ImportExport\Enums;

enum ExportJobStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Expired = 'expired';

    public function label(): string
    {
        return __("import_export::enums.export_job_status.{$this->value}");
    }
}
