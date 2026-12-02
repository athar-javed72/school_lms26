<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Exceptions\PeriodLocked;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Tenancy\Tenancy;

final class PeriodLockService
{
    public function __construct(
        private readonly ?AuditRecorder $auditRecorder = null,
    ) {}

    public function assertOpen(
        PeriodLockModule|string $module,
        ?int $branchId,
        DateTimeInterface|string $date,
    ): void {
        Tenancy::current()->requireOrganization();

        $moduleValue = $module instanceof PeriodLockModule ? $module->value : $module;
        $targetDate = CarbonImmutable::parse($date)->toDateString();
        $branchKeys = $branchId !== null ? [$branchId, 0] : [0];

        $locks = PeriodLock::query()
            ->where('module', $moduleValue)
            ->whereIn('branch_key', $branchKeys)
            ->whereDate('period_start', '<=', $targetDate)
            ->whereDate('period_end', '>=', $targetDate)
            ->get();

        foreach ($locks as $lock) {
            match ($lock->status) {
                PeriodLockStatus::Locked => throw new PeriodLocked($this->formatPeriodLabel($lock)),
                PeriodLockStatus::Unlocked => ($lock->relock_due_at === null || ! $lock->relock_due_at->isFuture())
                    ? throw new PeriodLocked($this->formatPeriodLabel($lock))
                    : null,
            };
        }
    }

    public function lock(
        PeriodLockModule|string $module,
        ?int $branchId,
        DateTimeInterface|string $periodStart,
        DateTimeInterface|string $periodEnd,
        int $lockedByUserId,
        ?string $reason = null,
    ): PeriodLock {
        $organizationId = Tenancy::current()->requireOrganization();
        $moduleEnum = $module instanceof PeriodLockModule ? $module : PeriodLockModule::from($module);
        $start = CarbonImmutable::parse($periodStart)->startOfDay()->toDateString();
        $end = CarbonImmutable::parse($periodEnd)->startOfDay()->toDateString();
        $branchKey = $branchId ?? 0;

        return DB::transaction(function () use (
            $organizationId,
            $moduleEnum,
            $branchId,
            $branchKey,
            $start,
            $end,
            $lockedByUserId,
            $reason,
        ): PeriodLock {
            /** @var PeriodLock|null $existing */
            $existing = PeriodLock::query()
                ->where('module', $moduleEnum->value)
                ->where('branch_key', $branchKey)
                ->whereDate('period_start', $start)
                ->lockForUpdate()
                ->first();

            $now = now();
            $oldValues = null;

            if ($existing !== null) {
                $oldValues = [
                    'status' => $existing->status->value,
                    'relock_due_at' => $existing->relock_due_at?->format('Y-m-d H:i:s'),
                ];

                $existing->period_end = CarbonImmutable::parse($end);
                $existing->status = PeriodLockStatus::Locked;
                $existing->locked_at = CarbonImmutable::instance($now);
                $existing->locked_by = $lockedByUserId;
                $existing->unlocked_at = null;
                $existing->unlocked_by = null;
                $existing->relock_due_at = null;
                $existing->updated_by = $lockedByUserId;
                $existing->save();
                $lock = $existing;
            } else {
                /** @var PeriodLock $lock */
                $lock = PeriodLock::query()->create([
                    'branch_id' => $branchId,
                    'module' => $moduleEnum,
                    'period_start' => $start,
                    'period_end' => $end,
                    'status' => PeriodLockStatus::Locked,
                    'locked_at' => $now,
                    'locked_by' => $lockedByUserId,
                    'created_by' => $lockedByUserId,
                    'updated_by' => $lockedByUserId,
                ]);
            }

            $this->recordAudit(
                action: 'core.period_lock.locked',
                lock: $lock,
                organizationId: $organizationId,
                userId: $lockedByUserId,
                oldValues: $oldValues,
                newValues: [
                    'module' => $lock->module->value,
                    'branch_id' => $lock->branch_id,
                    'period_start' => $start,
                    'period_end' => $end,
                    'status' => PeriodLockStatus::Locked->value,
                ],
                reason: $reason,
            );

            return $lock;
        });
    }

    public function unlock(
        PeriodLock $periodLock,
        int $unlockedByUserId,
        DateTimeInterface $relockDueAt,
        ?int $unlockRequestId = null,
        ?string $reason = null,
    ): PeriodLock {
        $organizationId = Tenancy::current()->requireOrganization();
        $dueAt = CarbonImmutable::instance($relockDueAt);

        if (! $dueAt->isFuture()) {
            throw new DomainRuleViolation(
                errorCode: 'core.period_unlock_invalid_due_at',
                translationKey: 'core::errors.period_unlock_invalid_due_at',
            );
        }

        return DB::transaction(function () use (
            $periodLock,
            $organizationId,
            $unlockedByUserId,
            $dueAt,
            $unlockRequestId,
            $reason,
        ): PeriodLock {
            /** @var PeriodLock $lockedRow */
            $lockedRow = PeriodLock::query()
                ->whereKey($periodLock->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = [
                'status' => $lockedRow->status->value,
                'relock_due_at' => $lockedRow->relock_due_at?->format('Y-m-d H:i:s'),
            ];

            $lockedRow->status = PeriodLockStatus::Unlocked;
            $lockedRow->unlocked_at = CarbonImmutable::now();
            $lockedRow->unlocked_by = $unlockedByUserId;
            $lockedRow->unlock_request_id = $unlockRequestId;
            $lockedRow->relock_due_at = $dueAt;
            $lockedRow->updated_by = $unlockedByUserId;
            $lockedRow->save();

            $this->recordAudit(
                action: 'core.period_lock.unlocked',
                lock: $lockedRow,
                organizationId: $organizationId,
                userId: $unlockedByUserId,
                oldValues: $oldValues,
                newValues: [
                    'status' => PeriodLockStatus::Unlocked->value,
                    'unlock_request_id' => $unlockRequestId,
                    'relock_due_at' => $dueAt->format('Y-m-d H:i:s'),
                ],
                reason: $reason,
            );

            return $lockedRow;
        });
    }

    private function formatPeriodLabel(PeriodLock $lock): string
    {
        return sprintf(
            '%s (%s to %s)',
            $lock->module->value,
            $lock->period_start->toDateString(),
            $lock->period_end->toDateString(),
        );
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordAudit(
        string $action,
        PeriodLock $lock,
        int $organizationId,
        int $userId,
        ?array $oldValues,
        ?array $newValues,
        ?string $reason,
    ): void {
        $recorder = $this->auditRecorder ?? (app()->bound(AuditRecorder::class) ? app(AuditRecorder::class) : null);
        if ($recorder === null) {
            return;
        }

        $recorder->record(new AuditEntry(
            action: $action,
            module: 'core',
            auditableType: 'period_lock',
            auditableId: $lock->id,
            auditableUuid: $lock->uuid,
            oldValues: $oldValues,
            newValues: $newValues,
            reason: $reason,
            metadata: [
                'organization_id' => $organizationId,
                'branch_id' => $lock->branch_id,
                'user_id' => $userId,
            ],
        ));
    }
}
