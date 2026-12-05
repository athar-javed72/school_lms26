<?php

declare(strict_types=1);

namespace Modules\Core\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Support\Authorization\BasePolicy;

final class BulkOperationPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $actor->getAuthIdentifier() !== null;
    }

    public function view(Authenticatable $actor, BulkOperation $record): bool
    {
        if ((int) $record->user_id === (int) $actor->getAuthIdentifier()) {
            return true;
        }

        return $this->allows($actor, 'core.bulk_operation.view', $record);
    }
}
