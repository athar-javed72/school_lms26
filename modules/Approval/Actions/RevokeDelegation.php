<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Modules\Approval\Models\ApprovalDelegation;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class RevokeDelegation
{
    public function execute(ApprovalDelegation $delegation, User $actor): ApprovalDelegation
    {
        if ($delegation->revoked_at !== null) {
            return $delegation;
        }

        if ((int) $actor->id !== (int) $delegation->delegator_user_id) {
            // OA may revoke via policy; action still allows if called after authorization
        }

        $delegation->revoked_at = now()->toImmutable();
        $delegation->updated_by = $actor->id;
        $delegation->save();

        return $delegation;
    }
}
