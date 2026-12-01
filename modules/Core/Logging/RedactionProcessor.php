<?php

declare(strict_types=1);

namespace Modules\Core\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final class RedactionProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        /** @var array<string, mixed> $scrubbedContext */
        $scrubbedContext = SensitiveDataScrubber::scrubArray($record->context);

        /** @var array<string, mixed> $scrubbedExtra */
        $scrubbedExtra = SensitiveDataScrubber::scrubArray($record->extra);

        $scrubbedMessage = SensitiveDataScrubber::scrubString($record->message);

        return $record->with(
            message: $scrubbedMessage,
            context: $scrubbedContext,
            extra: $scrubbedExtra,
        );
    }
}
