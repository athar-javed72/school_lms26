<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class SaveEducationLevelProgression
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        EducationLevel $fromLevel,
        EducationLevel $toLevel,
        AcademicTrack $track,
        bool $isDefault,
        int $actorUserId,
    ): EducationLevelProgression {
        $organizationId = Tenancy::current()->requireOrganization();

        if ((int) $fromLevel->id === (int) $toLevel->id) {
            throw new DomainRuleViolation(
                errorCode: 'academic.progression_same_level',
                translationKey: 'academic::errors.progression_same_level',
            );
        }

        // DEC-52 allows progression to a level in another institution of the same organization.
        return DB::transaction(function () use ($fromLevel, $toLevel, $track, $isDefault, $actorUserId, $organizationId): EducationLevelProgression {
            if ($isDefault) {
                EducationLevelProgression::withoutAuditing(static function () use ($fromLevel, $toLevel, $track, $actorUserId): void {
                    EducationLevelProgression::query()
                        ->where('from_level_id', $fromLevel->id)
                        ->where('track', $track->value)
                        ->where('is_default', true)
                        ->where('to_level_id', '!=', $toLevel->id)
                        ->update([
                            'is_default' => false,
                            'updated_by' => $actorUserId,
                        ]);
                });
            }

            /** @var EducationLevelProgression|null $existing */
            $existing = EducationLevelProgression::query()
                ->where('from_level_id', $fromLevel->id)
                ->where('to_level_id', $toLevel->id)
                ->lockForUpdate()
                ->first();

            $old = $existing !== null ? [
                'track' => $existing->track->value,
                'is_default' => $existing->is_default,
            ] : null;

            /** @var EducationLevelProgression $progression */
            $progression = EducationLevelProgression::withoutAuditing(static function () use ($existing, $fromLevel, $toLevel, $track, $isDefault, $actorUserId): EducationLevelProgression {
                if ($existing !== null) {
                    $existing->track = $track;
                    $existing->is_default = $isDefault;
                    $existing->updated_by = $actorUserId;
                    $existing->save();

                    return $existing;
                }

                return EducationLevelProgression::query()->create([
                    'from_level_id' => $fromLevel->id,
                    'to_level_id' => $toLevel->id,
                    'track' => $track,
                    'is_default' => $isDefault,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]);
            });

            $this->audit->record(new AuditEntry(
                action: $existing !== null ? 'academic.progression.updated' : 'academic.progression.created',
                module: 'academic',
                auditableType: 'education_level',
                auditableId: (int) $fromLevel->id,
                auditableUuid: $fromLevel->uuid,
                oldValues: $old,
                newValues: [
                    'from_level_code' => $fromLevel->code,
                    'to_level_code' => $toLevel->code,
                    'to_institution_id' => (int) $toLevel->institution_id,
                    'track' => $track->value,
                    'is_default' => $isDefault,
                ],
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $progression;
        });
    }
}
