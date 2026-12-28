<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class UpdateSession
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Dates are editable only in planning; name is immutable after active (or closing/closed).
     *
     * @param  array{
     *     name?: string,
     *     starts_on?: CarbonImmutable|string,
     *     ends_on?: CarbonImmutable|string,
     *     admission_opens_on?: CarbonImmutable|string|null,
     *     admission_closes_on?: CarbonImmutable|string|null,
     *     promotion_date?: CarbonImmutable|string|null
     * }  $data
     */
    public function execute(AcademicSession $session, array $data, int $actorUserId, ?string $reason = null): AcademicSession
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($session, $data, $actorUserId, $organizationId, $reason): AcademicSession {
            /** @var AcademicSession $locked */
            $locked = AcademicSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === SessionStatus::Closed) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_closed_readonly',
                    translationKey: 'academic::errors.session_closed_readonly',
                );
            }

            $old = [
                'name' => $locked->name,
                'starts_on' => $locked->starts_on->toDateString(),
                'ends_on' => $locked->ends_on->toDateString(),
                'admission_opens_on' => $locked->admission_opens_on?->toDateString(),
                'admission_closes_on' => $locked->admission_closes_on?->toDateString(),
                'promotion_date' => $locked->promotion_date?->toDateString(),
            ];

            $newName = array_key_exists('name', $data) ? trim((string) $data['name']) : $locked->name;
            if ($locked->status !== SessionStatus::Planning && $newName !== $locked->name) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_name_locked',
                    translationKey: 'academic::errors.session_name_locked',
                );
            }

            $newStartsOn = array_key_exists('starts_on', $data) && $data['starts_on'] !== ''
                ? CarbonImmutable::parse($data['starts_on'])->startOfDay()
                : $locked->starts_on;
            $newEndsOn = array_key_exists('ends_on', $data) && $data['ends_on'] !== ''
                ? CarbonImmutable::parse($data['ends_on'])->startOfDay()
                : $locked->ends_on;
            $newAdmissionOpens = array_key_exists('admission_opens_on', $data)
                ? $this->nullableDate($data['admission_opens_on'])
                : $locked->admission_opens_on;
            $newAdmissionCloses = array_key_exists('admission_closes_on', $data)
                ? $this->nullableDate($data['admission_closes_on'])
                : $locked->admission_closes_on;
            $newPromotion = array_key_exists('promotion_date', $data)
                ? $this->nullableDate($data['promotion_date'])
                : $locked->promotion_date;

            $datesChanged = $newStartsOn->toDateString() !== $locked->starts_on->toDateString()
                || $newEndsOn->toDateString() !== $locked->ends_on->toDateString()
                || $newAdmissionOpens?->toDateString() !== $locked->admission_opens_on?->toDateString()
                || $newAdmissionCloses?->toDateString() !== $locked->admission_closes_on?->toDateString()
                || $newPromotion?->toDateString() !== $locked->promotion_date?->toDateString();

            if ($locked->status !== SessionStatus::Planning && $datesChanged) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_dates_locked',
                    translationKey: 'academic::errors.session_dates_locked',
                );
            }

            if (! $newEndsOn->greaterThan($newStartsOn)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_invalid_dates',
                    translationKey: 'academic::errors.session_invalid_dates',
                );
            }

            if ($newAdmissionOpens !== null && $newAdmissionCloses !== null && $newAdmissionCloses->lessThan($newAdmissionOpens)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.session_invalid_admission_window',
                    translationKey: 'academic::errors.session_invalid_admission_window',
                );
            }

            if ($newName !== $locked->name) {
                $duplicate = AcademicSession::query()
                    ->where('institution_id', $locked->institution_id)
                    ->where('track', $locked->track->value)
                    ->where('name', $newName)
                    ->where('id', '!=', $locked->id)
                    ->exists();

                if ($duplicate) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.session_name_exists',
                        translationKey: 'academic::errors.session_name_exists',
                        context: ['name' => $newName],
                    );
                }
            }

            AcademicSession::withoutAuditing(static function () use (
                $locked,
                $newName,
                $newStartsOn,
                $newEndsOn,
                $newAdmissionOpens,
                $newAdmissionCloses,
                $newPromotion,
                $actorUserId,
            ): void {
                $locked->fill([
                    'name' => $newName,
                    'starts_on' => $newStartsOn->toDateString(),
                    'ends_on' => $newEndsOn->toDateString(),
                    'admission_opens_on' => $newAdmissionOpens?->toDateString(),
                    'admission_closes_on' => $newAdmissionCloses?->toDateString(),
                    'promotion_date' => $newPromotion?->toDateString(),
                    'updated_by' => $actorUserId,
                ])->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.session.updated',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'starts_on' => $locked->starts_on->toDateString(),
                    'ends_on' => $locked->ends_on->toDateString(),
                    'admission_opens_on' => $locked->admission_opens_on?->toDateString(),
                    'admission_closes_on' => $locked->admission_closes_on?->toDateString(),
                    'promotion_date' => $locked->promotion_date?->toDateString(),
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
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
