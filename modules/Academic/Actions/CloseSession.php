<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Events\SessionClosed;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;

final class CloseSession
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionCloseCheckRegistry $closeChecks,
        private readonly PeriodLockService $periodLocks,
    ) {}

    public function execute(AcademicSession $session, int $actorUserId, string $reason): AcademicSession
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $trimmedReason = trim($reason);

        if (mb_strlen($trimmedReason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'academic.reason_required',
                translationKey: 'academic::errors.reason_required',
            );
        }

        return DB::transaction(function () use ($session, $actorUserId, $trimmedReason, $organizationId): AcademicSession {
            /** @var AcademicSession $locked */
            $locked = AcademicSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== SessionStatus::Closing) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_not_closing',
                    translationKey: 'academic::errors.session_not_closing',
                );
            }

            $results = $this->closeChecks->run($locked);
            $failures = array_values(array_filter($results, static fn ($result): bool => ! $result->passed));

            if ($failures !== []) {
                $messages = implode('; ', array_map(static fn ($item): string => $item->message, $failures));

                throw new DomainRuleViolation(
                    errorCode: 'academic.session_close_blocked',
                    translationKey: 'academic::errors.session_close_blocked',
                    context: ['reasons' => $messages],
                );
            }

            // Decision G: lock only module "session" for each branch of this session's institution.
            $branches = Branch::query()
                ->where('institution_id', $locked->institution_id)
                ->orderBy('id')
                ->get();

            $locksApplied = 0;
            $cursor = $locked->starts_on->startOfMonth();
            $lastMonth = $locked->ends_on->startOfMonth();

            while ($cursor->lessThanOrEqualTo($lastMonth)) {
                $monthStart = $cursor->toDateString();
                $monthEnd = $cursor->endOfMonth()->toDateString();

                foreach ($branches as $branch) {
                    $this->periodLocks->lock(
                        module: PeriodLockModule::Session,
                        branchId: (int) $branch->id,
                        periodStart: $monthStart,
                        periodEnd: $monthEnd,
                        lockedByUserId: $actorUserId,
                        reason: $trimmedReason,
                    );
                    $locksApplied++;
                }

                $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
            }

            $closedAt = CarbonImmutable::now('UTC');

            AcademicSession::withoutAuditing(static function () use ($locked, $closedAt, $actorUserId): void {
                $locked->status = SessionStatus::Closed;
                $locked->closed_at = $closedAt;
                $locked->closed_by = $actorUserId;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.session.closed',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['status' => SessionStatus::Closing->value],
                newValues: [
                    'status' => SessionStatus::Closed->value,
                    'closed_at' => $closedAt->format('Y-m-d H:i:s'),
                    'closed_by' => $actorUserId,
                    'period_locks_applied' => $locksApplied,
                    'period_lock_module' => PeriodLockModule::Session->value,
                ],
                reason: $trimmedReason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            SessionClosed::dispatch(
                $organizationId,
                (int) $locked->institution_id,
                (int) $locked->id,
                $locked->uuid,
                $locked->track->value,
                $locked->name,
                $actorUserId,
                $locksApplied,
            );

            return $locked;
        });
    }
}
