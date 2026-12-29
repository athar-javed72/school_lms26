<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class StartClosingSession
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(AcademicSession $session, int $actorUserId, ?string $reason = null): AcademicSession
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($session, $actorUserId, $organizationId, $reason): AcademicSession {
            /** @var AcademicSession $locked */
            $locked = AcademicSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== SessionStatus::Active) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_not_active',
                    translationKey: 'academic::errors.session_not_active',
                );
            }

            $compatibleTracks = $locked->track === AcademicTrack::Common
                ? [AcademicTrack::Common->value, AcademicTrack::National->value, AcademicTrack::Cambridge->value]
                : [$locked->track->value, AcademicTrack::Common->value];

            $successorExists = AcademicSession::query()
                ->where('institution_id', $locked->institution_id)
                ->whereIn('track', $compatibleTracks)
                ->whereIn('status', [SessionStatus::Planning->value, SessionStatus::Active->value])
                ->where('id', '!=', $locked->id)
                ->exists();

            if (! $successorExists) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_next_required',
                    translationKey: 'academic::errors.session_next_required',
                    context: ['track' => $locked->track->label()],
                );
            }

            $closingStartedAt = CarbonImmutable::now('UTC');

            AcademicSession::withoutAuditing(static function () use ($locked, $closingStartedAt, $actorUserId): void {
                $locked->status = SessionStatus::Closing;
                $locked->closing_started_at = $closingStartedAt;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.session.closing_started',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['status' => SessionStatus::Active->value],
                newValues: [
                    'status' => SessionStatus::Closing->value,
                    'closing_started_at' => $closingStartedAt->format('Y-m-d H:i:s'),
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
