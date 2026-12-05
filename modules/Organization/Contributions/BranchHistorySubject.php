<?php

declare(strict_types=1);

namespace Modules\Organization\Contributions;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Contracts\History\RecordHistorySubject;
use Modules\Organization\Models\Branch;

final class BranchHistorySubject implements RecordHistorySubject
{
    public function type(): string
    {
        return 'branch';
    }

    public function viewPermission(): string
    {
        return 'organization.branch.view';
    }

    public function findByUuid(string $uuid): ?Model
    {
        return Branch::query()->where('uuid', $uuid)->first();
    }
}
