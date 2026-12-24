<?php

declare(strict_types=1);

namespace Modules\ImportExport\Enums;

enum ImportJobStatus: string
{
    case Uploaded = 'uploaded';
    case Mapping = 'mapping';
    case Validating = 'validating';
    case Validated = 'validated';
    case Importing = 'importing';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Undone = 'undone';

    public function label(): string
    {
        return __("import_export::enums.import_job_status.{$this->value}");
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed,
            self::CompletedWithErrors,
            self::Failed,
            self::Cancelled,
            self::Undone,
        ], true);
    }
}
