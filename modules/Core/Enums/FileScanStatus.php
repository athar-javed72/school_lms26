<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum FileScanStatus: string
{
    case Pending = 'pending';
    case Clean = 'clean';
    case Infected = 'infected';
    case Skipped = 'skipped';

    public function label(): string
    {
        return __("core::enums.file_scan_status.{$this->value}");
    }
}
