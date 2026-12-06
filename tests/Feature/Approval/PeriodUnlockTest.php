<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Approval\Actions\DecideApprovalStep;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Exceptions\PeriodLocked;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Services\PeriodLockService;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('runs period_unlock end to end with SOD-10 and relock', function (): void {
    // Freeze before ActsAsRole so starts_on matches the locked period timeline.
    Carbon::setTestNow('2026-11-15 10:00:00');

    $fixture = TwoTenantFixture::create();
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    try {
        $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
            return app(PeriodLockService::class)->lock(
                PeriodLockModule::Attendance,
                $fixture->tenantA['branch1']->id,
                '2026-11-01',
                '2026-11-30',
                $accountant->id,
            );
        });

        ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);
        $request = app(SubmitApprovalRequest::class)->execute(
            requester: $accountant,
            requestType: 'period_unlock',
            payload: [
                'module' => 'attendance',
                'period_lock_uuid' => $lock->uuid,
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
                'duration_days' => 1,
                'reason' => 'Need to correct marks attendance',
            ],
            title: 'Unlock attendance',
            branchId: $fixture->tenantA['branch1']->id,
        );

        expect($request->status)->toBe(ApprovalRequestStatus::Pending);

        // SOD-10 / BR-APR-01: accountant cannot approve own request
        expect(static fn () => app(DecideApprovalStep::class)->execute(
            $request,
            $accountant,
            ApprovalActionType::Approved,
        ))->toThrow(DomainRuleViolation::class);

        ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
        $approved = app(DecideApprovalStep::class)->execute($request->fresh(), $principal, ApprovalActionType::Approved);

        expect($approved->status)->toBe(ApprovalRequestStatus::Approved);

        $lock->refresh();
        expect($lock->status)->toBe(PeriodLockStatus::Unlocked);
        expect($lock->relock_due_at)->not->toBeNull();

        inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($fixture): void {
            app(PeriodLockService::class)->assertOpen(PeriodLockModule::Attendance, $fixture->tenantA['branch1']->id, '2026-11-10');
        });

        Carbon::setTestNow('2026-11-16 12:00:00');
        $this->artisan('core:relock-periods')->assertSuccessful();

        $lock->refresh();
        expect($lock->status)->toBe(PeriodLockStatus::Locked);

        inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($fixture): void {
            expect(static fn () => app(PeriodLockService::class)->assertOpen(
                PeriodLockModule::Attendance,
                $fixture->tenantA['branch1']->id,
                '2026-11-10',
            ))->toThrow(PeriodLocked::class);
        });
    } finally {
        Carbon::setTestNow();
    }
});

it('submits unlock request from SCR-CORE-003 route', function (): void {
    $fixture = TwoTenantFixture::create();
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = $fixture->tenantA['domain']->domain;

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Examination,
            $fixture->tenantA['branch1']->id,
            '2026-10-01',
            '2026-10-31',
            $accountant->id,
        );
    });

    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);

    $response = $this->post("http://{$host}/app/core/period-locks/unlock-request", [
        'period_lock_uuid' => $lock->uuid,
        'duration_days' => 2,
        'reason' => 'Exam correction window needed',
    ]);

    $response->assertRedirect();
    expect(PeriodLock::query()->whereKey($lock->id)->first()?->status)->toBe(PeriodLockStatus::Locked);
});
