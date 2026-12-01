<?php

declare(strict_types=1);

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Services\ReadinessChecker;

final class SmokeQueueCommand extends Command
{
    protected $signature = 'core:smoke-queue
        {--queue=default : Queue name to test}
        {--timeout=5 : Maximum wait in seconds}';

    protected $description = 'Verify queue round trip by dispatching a probe job and awaiting cache completion.';

    public function handle(ReadinessChecker $checker): int
    {
        $queueName = (string) $this->option('queue');
        $timeout = max(1, (int) $this->option('timeout'));

        $result = $checker->checkQueueRoundTrip($timeout, $queueName);

        if ($result['status'] !== 'ok') {
            $error = $result['error'] ?? 'UnknownError';
            $this->error("Queue round trip failed on [{$queueName}]: {$error}");

            return self::FAILURE;
        }

        $this->info("PASS: Queue round trip on [{$queueName}] completed in {$result['latency_ms']} ms.");

        return self::SUCCESS;
    }
}
