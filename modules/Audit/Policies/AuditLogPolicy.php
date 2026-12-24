<?php

declare(strict_types=1);

namespace Modules\Audit\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Support\Authorization\BasePolicy;

final class AuditLogPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'audit.log.view');
    }

    public function view(Authenticatable $actor, AuditLog $record): bool
    {
        return $this->allows($actor, 'audit.log.view', $record);
    }

    public function viewHistory(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'audit.record_history.view');
    }

    public function export(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'audit.log.export');
    }
}
