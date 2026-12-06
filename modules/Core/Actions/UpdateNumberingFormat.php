<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\NumberingScopeType;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Modules\Core\Tenancy\Tenancy;

final class UpdateNumberingFormat
{
    public function __construct(
        private readonly NumberingFormatRegistry $registry,
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(string $sequenceKey, string $format, ?int $nextValue, int $userId): NumberingSequence
    {
        $definition = $this->registry->get($sequenceKey);
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($definition, $sequenceKey, $format, $nextValue, $userId, $organizationId): NumberingSequence {
            /** @var NumberingSequence|null $sequence */
            $sequence = NumberingSequence::query()
                ->where('sequence_key', $sequenceKey)
                ->where('scope_type', NumberingScopeType::Organization)
                ->where('scope_id', $organizationId)
                ->lockForUpdate()
                ->first();

            $oldFormat = $sequence === null ? $definition->format : $sequence->format;
            $oldNext = $sequence === null ? 1 : $sequence->next_value;

            if ($nextValue !== null && $nextValue < $oldNext) {
                throw new DomainRuleViolation(
                    errorCode: 'core.numbering_counter_reduced',
                    translationKey: 'core::errors.numbering_counter_reduced',
                );
            }

            if ($sequence === null) {
                $sequence = new NumberingSequence([
                    'sequence_key' => $sequenceKey,
                    'scope_type' => NumberingScopeType::Organization,
                    'scope_id' => $organizationId,
                    'period_key' => '',
                    'padding' => $definition->padding,
                    'is_gapless' => $definition->isGapless,
                    'reset_policy' => $definition->resetPolicy,
                    'created_by' => $userId,
                    'next_value' => $nextValue ?? 1,
                ]);
            } elseif ($nextValue !== null) {
                $sequence->next_value = $nextValue;
            }

            $sequence->format = $format;
            $sequence->updated_by = $userId;
            $sequence->save();

            $this->audit->record(new AuditEntry(
                action: 'core.numbering.updated',
                module: 'core',
                auditableType: 'numbering_sequence',
                auditableId: (int) $sequence->id,
                oldValues: ['format' => $oldFormat, 'next_value' => $oldNext],
                newValues: ['format' => $sequence->format, 'next_value' => $sequence->next_value],
                reason: null,
            ));

            return $sequence;
        });
    }
}
