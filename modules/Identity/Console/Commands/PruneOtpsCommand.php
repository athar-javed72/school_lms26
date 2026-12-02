<?php

declare(strict_types=1);

namespace Modules\Identity\Console\Commands;

use Illuminate\Console\Command;
use Modules\Identity\Services\OtpService;

final class PruneOtpsCommand extends Command
{
    protected $signature = 'identity:prune-otps';

    protected $description = 'Delete expired and consumed one-time passwords';

    public function handle(OtpService $otpService): int
    {
        $deleted = $otpService->pruneExpired();
        $this->components->info("Pruned {$deleted} OTP row(s).");

        return self::SUCCESS;
    }
}
