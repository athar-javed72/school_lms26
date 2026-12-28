<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Events\SessionActivated;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class ActivateSession
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly AcademicClassUsage $classUsage,
    ) {}

    /**
     * Evaluate D06 6.6 + D07 7.17 preconditions without mutating state (for SCR-ACD-004).
     *
     * @return list<array{key: string, passed: bool, message: string}>
     */
    public function evaluatePreconditions(AcademicSession $session): array
    {
        $today = CarbonImmutable::now($this->timezone())->startOfDay();
        $isPlanning = $session->status === SessionStatus::Planning;
        $sameTrackActive = $this->hasActiveSameTrack($session);
        $trackConflict = $this->hasCommonTrackConflict($session);
        $startReached = ! $session->starts_on->startOfDay()->greaterThan($today);
        $hasClasses = $this->classUsage->sessionHasClasses($session);

        return [
            [
                'key' => 'status_planning',
                'passed' => $isPlanning,
                'message' => $isPlanning
                    ? __('academic::screens.activate.checks.status_planning_ok')
                    : __('academic::errors.session_not_planning'),
            ],
            [
                'key' => 'no_active_same_track',
                'passed' => ! $sameTrackActive,
                'message' => ! $sameTrackActive
                    ? __('academic::screens.activate.checks.same_track_ok')
                    : __('academic::errors.session_active_exists', ['track' => $session->track->label()]),
            ],
            [
                'key' => 'common_track_rule',
                'passed' => ! $trackConflict,
                'message' => ! $trackConflict
                    ? __('academic::screens.activate.checks.track_rule_ok')
                    : __('academic::errors.session_common_track_conflict'),
            ],
            [
                'key' => 'start_date_reached',
                'passed' => $startReached,
                'message' => $startReached
                    ? __('academic::screens.activate.checks.start_date_ok')
                    : __('academic::errors.session_start_date_not_reached', ['date' => $session->starts_on->toDateString()]),
            ],
            [
                'key' => 'has_classes',
                'passed' => $hasClasses,
                'message' => $hasClasses
                    ? __('academic::screens.activate.checks.has_classes_ok')
                    : __('academic::errors.session_requires_class'),
            ],
        ];
    }

    public function execute(
        AcademicSession $session,
        int $actorUserId,
        bool $overrideStartDate = false,
        ?string $reason = null,
    ): AcademicSession {
        $organizationId = Tenancy::current()->requireOrganization();
        $trimmedReason = $reason !== null ? trim($reason) : null;

        return DB::transaction(function () use (
            $session,
            $actorUserId,
            $overrideStartDate,
            $trimmedReason,
            $organizationId,
        ): AcademicSession {
            // Lock all sessions for this institution to serialize track-conflict checks.
            AcademicSession::query()
                ->where('institution_id', $session->institution_id)
                ->lockForUpdate()
                ->get();

            /** @var AcademicSession $locked */
            $locked = AcademicSession::query()
                ->whereKey($session->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SessionStatus::Planning) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_not_planning',
                    translationKey: 'academic::errors.session_not_planning',
                );
            }

            if ($this->hasActiveSameTrack($locked)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_active_exists',
                    translationKey: 'academic::errors.session_active_exists',
                    context: ['track' => $locked->track->label()],
                );
            }

            if ($this->hasCommonTrackConflict($locked)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_common_track_conflict',
                    translationKey: 'academic::errors.session_common_track_conflict',
                );
            }

            $today = CarbonImmutable::now($this->timezone())->startOfDay();
            $startReached = ! $locked->starts_on->startOfDay()->greaterThan($today);

            if (! $startReached) {
                if (! $overrideStartDate || $trimmedReason === null || mb_strlen($trimmedReason) < 10) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.session_start_date_not_reached',
                        translationKey: 'academic::errors.session_start_date_not_reached',
                        context: ['date' => $locked->starts_on->toDateString()],
                    );
                }
            }

            if (! $this->classUsage->sessionHasClasses($locked)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_requires_class',
                    translationKey: 'academic::errors.session_requires_class',
                );
            }

            $activatedAt = CarbonImmutable::now('UTC');

            AcademicSession::withoutAuditing(static function () use ($locked, $activatedAt, $actorUserId): void {
                $locked->status = SessionStatus::Active;
                $locked->activated_at = $activatedAt;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.session.activated',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['status' => SessionStatus::Planning->value],
                newValues: [
                    'status' => SessionStatus::Active->value,
                    'activated_at' => $activatedAt->format('Y-m-d H:i:s'),
                    'override_start_date' => ! $startReached,
                ],
                reason: $trimmedReason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            SessionActivated::dispatch(
                $organizationId,
                (int) $locked->institution_id,
                (int) $locked->id,
                $locked->uuid,
                $locked->track->value,
                $locked->name,
                $actorUserId,
            );

            return $locked;
        });
    }

    private function hasActiveSameTrack(AcademicSession $session): bool
    {
        return AcademicSession::query()
            ->where('institution_id', $session->institution_id)
            ->where('track', $session->track->value)
            ->where('status', SessionStatus::Active->value)
            ->where('id', '!=', $session->id)
            ->exists();
    }

    private function hasCommonTrackConflict(AcademicSession $session): bool
    {
        $query = AcademicSession::query()
            ->where('institution_id', $session->institution_id)
            ->where('status', SessionStatus::Active->value)
            ->where('id', '!=', $session->id);

        if ($session->track === AcademicTrack::Common) {
            return $query->whereIn('track', [AcademicTrack::National->value, AcademicTrack::Cambridge->value])->exists();
        }

        return $query->where('track', AcademicTrack::Common->value)->exists();
    }

    private function timezone(): string
    {
        $tz = Tenancy::current()->timezone;

        return is_string($tz) && $tz !== '' ? $tz : 'Asia/Karachi';
    }
}
