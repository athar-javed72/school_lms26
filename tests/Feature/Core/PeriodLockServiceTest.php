<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\PeriodLocked;
use Modules\Core\Services\PeriodLockService;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('throws PeriodLocked inside a locked month and allows writes only while unlocked before relock_due_at', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $branchId = $fixture->tenantA['branch1']->id;

    Carbon::setTestNow('2026-11-15 12:00:00');

    try {
        inBranch($fixture->orgA, $branchId, static function () use ($branchId, $user): void {
            $service = app(PeriodLockService::class);

            // Unlocked initially
            $service->assertOpen(PeriodLockModule::Fee, $branchId, '2026-11-10');

            $lock = $service->lock(
                module: PeriodLockModule::Fee,
                branchId: $branchId,
                periodStart: '2026-11-01',
                periodEnd: '2026-11-30',
                lockedByUserId: $user->id,
                reason: 'Month-end fee reconciliation closed',
            );

            assertAudited('core.period_lock.locked', $lock, 'Month-end fee reconciliation closed');

            expect(static fn () => $service->assertOpen(PeriodLockModule::Fee, $branchId, '2026-11-10'))
                ->toThrow(PeriodLocked::class);

            // Different month remains open
            $service->assertOpen(PeriodLockModule::Fee, $branchId, '2026-12-01');

            // Unlock with future relock_due_at passes
            $service->unlock(
                periodLock: $lock,
                unlockedByUserId: $user->id,
                relockDueAt: now()->addHours(4),
                unlockRequestId: null,
                reason: 'Approved correction window',
            );

            assertAudited('core.period_lock.unlocked', $lock, 'Approved correction window');

            $service->assertOpen(PeriodLockModule::Fee, $branchId, '2026-11-10');

            // Once relock_due_at expires, PeriodLocked is thrown again
            Carbon::setTestNow('2026-11-15 17:00:00');

            expect(static fn () => $service->assertOpen(PeriodLockModule::Fee, $branchId, '2026-11-10'))
                ->toThrow(PeriodLocked::class);
        });
    } finally {
        Carbon::setTestNow();
    }
});
