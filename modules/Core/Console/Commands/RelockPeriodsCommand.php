<?php

declare(strict_types=1);

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Organization;

final class RelockPeriodsCommand extends Command
{
    protected $signature = 'core:relock-periods';

    protected $description = 'Relock periods whose temporary unlock window has expired';

    public function handle(): int
    {
        $count = 0;
        $organizations = Organization::query()->orderBy('id')->get();
        $context = Tenancy::current();

        foreach ($organizations as $organization) {
            $previous = $context->snapshot();

            try {
                Tenancy::actAs($organization);

                $expired = PeriodLock::query()
                    ->where('status', PeriodLockStatus::Unlocked->value)
                    ->whereNotNull('relock_due_at')
                    ->where('relock_due_at', '<=', now())
                    ->get();

                foreach ($expired as $lock) {
                    $lock->status = PeriodLockStatus::Locked;
                    $lock->relock_due_at = null;
                    $lock->unlocked_at = null;
                    $lock->unlocked_by = null;
                    $lock->unlock_request_id = null;
                    $lock->locked_at = now()->toImmutable();
                    $lock->save();
                    $count++;
                }
            } finally {
                $context->restore($previous);
                Tenancy::syncLaravelContext($context);
            }
        }

        $this->info("Relocked {$count} period(s).");

        return self::SUCCESS;
    }
}
