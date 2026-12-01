<?php

declare(strict_types=1);

namespace Modules\Core\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

final class DarsoraJsonFormatter extends JsonFormatter
{
    public function format(LogRecord $record): string
    {
        $normalized = SensitiveDataScrubber::scrubArray($this->normalizeRecord($record));

        return $this->toJson($normalized, true).($this->appendNewline ? "\n" : '');
    }
}
