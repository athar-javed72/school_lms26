<?php

declare(strict_types=1);

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Models\IdempotencyKey;
use Modules\Core\Tenancy\Tenancy;

final class PurgeIdempotencyKeysCommand extends Command
{
    protected $signature = 'core:purge-idempotency-keys';

    protected $description = 'Purge expired idempotency keys older than their 24-hour TTL.';

    public function handle(): int
    {
        $deletedTotal = Tenancy::bypass(static function (): int {
            $deleted = 0;
            $cutoff = now();

            do {
                $count = IdempotencyKey::query()
                    ->where('expires_at', '<=', $cutoff)
                    ->limit(1000)
                    ->delete();

                $deleted += $count;
            } while ($count === 1000);

            return $deleted;
        }, 'Hourly scheduled purge of expired idempotency keys');

        $this->info("Purged {$deletedTotal} expired idempotency key(s).");

        return self::SUCCESS;
    }
}
