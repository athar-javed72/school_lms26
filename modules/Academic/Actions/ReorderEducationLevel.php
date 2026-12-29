<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class ReorderEducationLevel
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(EducationLevel $level, string $direction, int $actorUserId): EducationLevel
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($level, $direction, $actorUserId, $organizationId): EducationLevel {
            $levels = EducationLevel::query()
                ->where('institution_id', $level->institution_id)
                ->orderBy('display_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->values();

            $index = $levels->search(static fn (EducationLevel $item): bool => (int) $item->id === (int) $level->id);
            if ($index === false) {
                return $level;
            }

            $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
            if ($swapIndex < 0 || $swapIndex >= $levels->count()) {
                return $levels[$index];
            }

            /** @var EducationLevel $current */
            $current = $levels[$index];
            /** @var EducationLevel $target */
            $target = $levels[$swapIndex];

            $oldOrder = $current->display_order;
            $targetOrder = $target->display_order;

            // Ensure swapped values differ even if two rows shared display_order.
            if ($oldOrder === $targetOrder) {
                $targetOrder = $direction === 'up' ? max(0, $oldOrder - 1) : $oldOrder + 1;
            }

            EducationLevel::withoutAuditing(static function () use ($current, $target, $oldOrder, $targetOrder, $actorUserId): void {
                $current->display_order = $targetOrder;
                $current->updated_by = $actorUserId;
                $current->save();

                $target->display_order = $oldOrder;
                $target->updated_by = $actorUserId;
                $target->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.education_level.reordered',
                module: 'academic',
                auditableType: 'education_level',
                auditableId: (int) $current->id,
                auditableUuid: $current->uuid,
                oldValues: ['display_order' => $oldOrder],
                newValues: ['display_order' => $targetOrder, 'direction' => $direction, 'swapped_with' => $target->code],
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $current;
        });
    }
}
