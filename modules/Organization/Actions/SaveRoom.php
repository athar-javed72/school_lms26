<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Enums\RoomType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;

final class SaveRoom
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        ?Room $room,
        Branch $branch,
        string $name,
        string $code,
        RoomType $type,
        int $capacity,
        ?string $floor,
    ): Room {
        $creating = $room === null;
        $room ??= new Room;
        $room->branch_id = $branch->id;
        $room->fill([
            'name' => $name,
            'code' => $code,
            'type' => $type,
            'capacity' => $capacity,
            'floor' => $floor,
            'is_active' => true,
        ])->save();

        $this->audit->record(new AuditEntry(
            action: $creating ? 'organization.room.created' : 'organization.room.updated',
            module: 'organization',
            auditableType: 'room',
            auditableId: (int) $room->id,
            auditableUuid: $room->uuid,
            newValues: ['name' => $name, 'code' => $code, 'type' => $type->value, 'capacity' => $capacity],
        ));

        return $room;
    }
}
