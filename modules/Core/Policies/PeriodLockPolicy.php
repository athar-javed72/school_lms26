<?php

declare(strict_types=1);

namespace Modules\Core\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Support\Authorization\BasePolicy;

final class PeriodLockPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'core.period_lock.view');
    }

    public function view(Authenticatable $actor, PeriodLock $record): bool
    {
        return $this->allows($actor, 'core.period_lock.view', $record);
    }

    public function lock(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'core.period_lock.lock');
    }
}
