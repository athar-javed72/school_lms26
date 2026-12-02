<?php

declare(strict_types=1);

namespace Modules\Organization\Enums;

enum RoomType: string
{
    case Classroom = 'classroom';
    case Lab = 'lab';
    case Library = 'library';
    case Hall = 'hall';
    case Office = 'office';

    public function label(): string
    {
        return __("organization::enums.room_type.{$this->value}");
    }
}
