<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\History;

use Illuminate\Database\Eloquent\Model;

interface RecordHistorySubject
{
    public function type(): string;

    public function viewPermission(): string;

    public function findByUuid(string $uuid): ?Model;
}
