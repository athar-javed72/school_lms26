<?php

declare(strict_types=1);

namespace Modules\Approval\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Core\Support\Authorization\BasePolicy;

final class ApprovalDelegationPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return true;
    }

    public function view(Authenticatable $actor, ApprovalDelegation $record): bool
    {
        $actorId = $this->userId($actor);

        if ($actorId === (int) $record->delegator_user_id || $actorId === (int) $record->delegate_user_id) {
            return true;
        }

        return $this->allows($actor, 'approval.delegation.view', $record);
    }

    public function create(Authenticatable $actor): bool
    {
        return true;
    }

    public function createForOthers(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'approval.delegation.create');
    }

    public function delete(Authenticatable $actor, ApprovalDelegation $record): bool
    {
        if ($this->userId($actor) === (int) $record->delegator_user_id) {
            return true;
        }

        return $this->allows($actor, 'approval.delegation.delete', $record);
    }
}
