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
use Modules\Organization\Models\Institution;

final class CreateSession
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{
     *     track: AcademicTrack,
     *     name: string,
     *     starts_on: CarbonImmutable|string,
     *     ends_on: CarbonImmutable|string,
     *     admission_opens_on?: CarbonImmutable|string|null,
     *     admission_closes_on?: CarbonImmutable|string|null,
     *     promotion_date?: CarbonImmutable|string|null
     * }  $data
     */
    public function execute(Institution $institution, array $data, int $actorUserId, ?string $reason = null): AcademicSession
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $track = $data['track'];
        $name = trim($data['name']);
        $startsOn = CarbonImmutable::parse($data['starts_on'])->startOfDay();
        $endsOn = CarbonImmutable::parse($data['ends_on'])->startOfDay();

        if (! $endsOn->greaterThan($startsOn)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.session_invalid_dates',
                translationKey: 'academic::errors.session_invalid_dates',
            );
        }

        $admissionOpens = $this->nullableDate($data['admission_opens_on'] ?? null);
        $admissionCloses = $this->nullableDate($data['admission_closes_on'] ?? null);
        if ($admissionOpens !== null && $admissionCloses !== null && $admissionCloses->lessThan($admissionOpens)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.session_invalid_admission_window',
                translationKey: 'academic::errors.session_invalid_admission_window',
            );
        }

        $promotionDate = $this->nullableDate($data['promotion_date'] ?? null);

        return DB::transaction(function () use (
            $institution,
            $track,
            $name,
            $startsOn,
            $endsOn,
            $admissionOpens,
            $admissionCloses,
            $promotionDate,
            $actorUserId,
            $organizationId,
            $reason,
        ): AcademicSession {
            $planningExists = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->where('track', $track->value)
                ->where('status', SessionStatus::Planning->value)
                ->lockForUpdate()
                ->exists();

            if ($planningExists) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_planning_exists',
                    translationKey: 'academic::errors.session_planning_exists',
                    context: ['track' => $track->label()],
                );
            }

            $nameExists = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->where('track', $track->value)
                ->where('name', $name)
                ->exists();

            if ($nameExists) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_name_exists',
                    translationKey: 'academic::errors.session_name_exists',
                    context: ['name' => $name],
                );
            }

            /** @var AcademicSession $session */
            $session = AcademicSession::withoutAuditing(static fn (): AcademicSession => AcademicSession::query()->create([
                'institution_id' => $institution->id,
                'track' => $track,
                'name' => $name,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'admission_opens_on' => $admissionOpens?->toDateString(),
                'admission_closes_on' => $admissionCloses?->toDateString(),
                'promotion_date' => $promotionDate?->toDateString(),
                'status' => SessionStatus::Planning,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]));

            $this->audit->record(new AuditEntry(
                action: 'academic.session.created',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $session->id,
                auditableUuid: $session->uuid,
                oldValues: null,
                newValues: [
                    'institution_id' => (int) $session->institution_id,
                    'track' => $session->track->value,
                    'name' => $session->name,
                    'starts_on' => $session->starts_on->toDateString(),
                    'ends_on' => $session->ends_on->toDateString(),
                    'admission_opens_on' => $session->admission_opens_on?->toDateString(),
                    'admission_closes_on' => $session->admission_closes_on?->toDateString(),
                    'promotion_date' => $session->promotion_date?->toDateString(),
                    'status' => $session->status->value,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $session;
        });
    }

    private function nullableDate(CarbonImmutable|string|null $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->startOfDay();
    }
}
