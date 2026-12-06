<?php

declare(strict_types=1);

namespace Modules\Approval\Approval;

use Carbon\CarbonImmutable;
use Modules\Approval\Contracts\ApprovalHandler;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Services\PeriodLockService;
use Modules\Identity\Models\User;

final class PeriodUnlockHandler implements ApprovalHandler
{
    public function __construct(
        private readonly PeriodLockService $locks,
    ) {}

    public function type(): string
    {
        return 'period_unlock';
    }

    public function rules(): array
    {
        return [
            'module' => ['required', 'string', 'in:'.implode(',', array_column(PeriodLockModule::cases(), 'value'))],
            'period_lock_uuid' => ['nullable', 'string', 'ulid'],
            'period_start' => ['required_without:period_lock_uuid', 'date'],
            'period_end' => ['required_without:period_lock_uuid', 'date', 'after_or_equal:period_start'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:14'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function validateSubmission(User $requester, array $payload, ?int $branchId): void
    {
        $lock = $this->resolveLock($payload, $branchId);

        if ($lock->status !== PeriodLockStatus::Locked) {
            throw new DomainRuleViolation(
                errorCode: 'approval.period_not_locked',
                translationKey: 'approval::errors.period_not_locked',
            );
        }

        $module = (string) ($payload['module'] ?? '');
        if ($module !== $lock->module->value) {
            throw new DomainRuleViolation(
                errorCode: 'approval.period_module_mismatch',
                translationKey: 'approval::errors.period_module_mismatch',
            );
        }
    }

    public function snapshotTargets(array $payload, ?int $branchId): array
    {
        $lock = $this->resolveLock($payload, $branchId);

        return [
            [
                'type' => 'period_lock',
                'id' => (int) $lock->id,
                'version' => $lock->updated_at?->format('Y-m-d H:i:s.u') ?? (string) $lock->updated_at,
            ],
        ];
    }

    public function summary(ApprovalRequest $request): array
    {
        $payload = $request->payload;

        return [
            'module' => (string) ($payload['module'] ?? ''),
            'period_start' => (string) ($payload['period_start'] ?? ''),
            'period_end' => (string) ($payload['period_end'] ?? ''),
            'duration_days' => (int) ($payload['duration_days'] ?? 0),
            'reason' => (string) ($payload['reason'] ?? ''),
            'period_lock_uuid' => (string) ($payload['period_lock_uuid'] ?? ''),
        ];
    }

    public function apply(ApprovalRequest $request): void
    {
        $payload = $request->payload;
        $lock = $this->resolveLock($payload, $request->branch_id);

        if ($lock->status === PeriodLockStatus::Unlocked
            && $lock->unlock_request_id !== null
            && (int) $lock->unlock_request_id === (int) $request->id
        ) {
            return;
        }

        $days = max(1, min(14, (int) ($payload['duration_days'] ?? 1)));
        $relockDueAt = CarbonImmutable::now()->addDays($days);

        $this->locks->unlock(
            periodLock: $lock,
            unlockedByUserId: (int) $request->requester_user_id,
            relockDueAt: $relockDueAt,
            unlockRequestId: (int) $request->id,
            reason: (string) ($payload['reason'] ?? null),
        );
    }

    public function onRejected(ApprovalRequest $request): void {}

    public function onReturned(ApprovalRequest $request): void {}

    public function onWithdrawn(ApprovalRequest $request): void {}

    public function bulkApprovable(): bool
    {
        return false;
    }

    public function allowsExpiry(): bool
    {
        return false;
    }

    public function harmlessChanges(): array
    {
        return [];
    }

    public function isMoneyType(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveLock(array $payload, ?int $branchId): PeriodLock
    {
        $uuid = $payload['period_lock_uuid'] ?? null;
        if (is_string($uuid) && $uuid !== '') {
            /** @var PeriodLock $lock */
            $lock = PeriodLock::query()->where('uuid', $uuid)->firstOrFail();

            return $lock;
        }

        $module = (string) ($payload['module'] ?? '');
        $start = (string) ($payload['period_start'] ?? '');
        $end = (string) ($payload['period_end'] ?? '');
        $branchKey = $branchId ?? 0;

        /** @var PeriodLock|null $lock */
        $lock = PeriodLock::query()
            ->where('module', $module)
            ->where('branch_key', $branchKey)
            ->whereDate('period_start', $start)
            ->whereDate('period_end', $end)
            ->first();

        if ($lock === null) {
            throw new DomainRuleViolation(
                errorCode: 'approval.period_lock_not_found',
                translationKey: 'approval::errors.period_lock_not_found',
            );
        }

        return $lock;
    }
}
