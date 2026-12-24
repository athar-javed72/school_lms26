<?php

declare(strict_types=1);

namespace Modules\ImportExport\Enums;

enum ImportJobRowStatus: string
{
    case Valid = 'valid';
    case Warning = 'warning';
    case Error = 'error';
    case Imported = 'imported';
    case Skipped = 'skipped';

    public function label(): string
    {
        return __("import_export::enums.import_job_row_status.{$this->value}");
    }
}
