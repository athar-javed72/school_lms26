<?php

declare(strict_types=1);

namespace Modules\Approval\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Core\Support\Authorization\BasePolicy;

final class ApprovalWorkflowPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'approval.workflow.view');
    }

    public function view(Authenticatable $actor, ApprovalWorkflow $record): bool
    {
        return $this->allows($actor, 'approval.workflow.view', $record);
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'approval.workflow.create');
    }

    public function update(Authenticatable $actor, ApprovalWorkflow $record): bool
    {
        return $this->allows($actor, 'approval.workflow.update', $record);
    }

    public function delete(Authenticatable $actor, ApprovalWorkflow $record): bool
    {
        return $this->allows($actor, 'approval.workflow.delete', $record);
    }
}
