<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Shift;

final class SaveShift
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<string>  $workingDays
     */
    public function execute(
        ?Shift $shift,
        Branch $branch,
        string $name,
        ?string $nameUr,
        string $startsAt,
        string $endsAt,
        array $workingDays,
        bool $isDefault,
    ): Shift {
        $creating = $shift === null;
        $shift ??= new Shift;
        $shift->branch_id = $branch->id;
        $shift->fill([
            'name' => $name,
            'name_ur' => $nameUr,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'working_days' => $workingDays,
            'is_default' => $isDefault,
        ])->save();

        $this->audit->record(new AuditEntry(
            action: $creating ? 'organization.shift.created' : 'organization.shift.updated',
            module: 'organization',
            auditableType: 'shift',
            auditableId: (int) $shift->id,
            auditableUuid: $shift->uuid,
            newValues: [
                'name' => $name,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'working_days' => $workingDays,
            ],
        ));

        return $shift;
    }
}
