<?php

declare(strict_types=1);

namespace Modules\Core\Logging;

use Illuminate\Log\Logger;

final class TapContextAndRedaction
{
    public function __construct(
        private readonly ContextProcessor $contextProcessor,
        private readonly RedactionProcessor $redactionProcessor,
    ) {}

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if (method_exists($monolog, 'pushProcessor')) {
            $monolog->pushProcessor($this->redactionProcessor);
            $monolog->pushProcessor($this->contextProcessor);
        }
    }
}
