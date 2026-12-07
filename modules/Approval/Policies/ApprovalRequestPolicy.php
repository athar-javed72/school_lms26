<?php

declare(strict_types=1);

namespace Modules\Approval\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Services\DelegationLookup;
use Modules\Core\Support\Authorization\BasePolicy;

final class ApprovalRequestPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'approval.request.view');
    }

    public function accessInbox(Authenticatable $actor): bool
    {
        return $this->userId($actor) > 0;
    }

    public function viewOwn(Authenticatable $actor): bool
    {
        return $this->userId($actor) > 0;
    }

    public function view(Authenticatable $actor, ApprovalRequest $record): bool
    {
        $actorId = $this->userId($actor);

        if ($actorId === (int) $record->requester_user_id) {
            return true;
        }

        if ($this->isAssigneeOrDelegate($actorId, $record)) {
            return true;
        }

        return $this->allows($actor, 'approval.request.view', $record);
    }

    public function approve(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'approval.request.approve');
    }

    public function withdraw(Authenticatable $actor, ApprovalRequest $record): bool
    {
        return $this->userId($actor) === (int) $record->requester_user_id
            && $record->status->canWithdraw();
    }

    public function resubmit(Authenticatable $actor, ApprovalRequest $record): bool
    {
        return $this->userId($actor) === (int) $record->requester_user_id
            && $record->status->value === 'returned';
    }

    private function isAssigneeOrDelegate(int $actorId, ApprovalRequest $record): bool
    {
        $pendingSteps = $record->steps()
            ->where('status', ApprovalStepStatus::Pending->value)
            ->pluck('id');

        if ($pendingSteps->isEmpty()) {
            // Also allow past assignees to view
            $wasAssignee = $record->steps()
                ->whereHas('assignees', static function ($q) use ($actorId): void {
                    $q->where('user_id', $actorId);
                })
                ->exists();

            return $wasAssignee;
        }

        $isAssignee = $record->steps()
            ->whereIn('id', $pendingSteps)
            ->whereHas('assignees', static function ($q) use ($actorId): void {
                $q->where('user_id', $actorId)
                    ->where('status', ApprovalAssigneeStatus::Pending->value);
            })
            ->exists();

        if ($isAssignee) {
            return true;
        }

        /** @var DelegationLookup $delegations */
        $delegations = app(DelegationLookup::class);
        $actingFor = $delegations->actingForUserIds($actorId, $record->request_type);

        return $record->steps()
            ->whereIn('id', $pendingSteps)
            ->whereHas('assignees', static function ($q) use ($actingFor): void {
                $q->whereIn('user_id', $actingFor)
                    ->where('status', ApprovalAssigneeStatus::Pending->value);
            })
            ->exists();
    }

    protected function recordIsOwn(int $userId, object $record): bool
    {
        if ($record instanceof ApprovalRequest && (int) $record->requester_user_id === $userId) {
            return true;
        }

        return parent::recordIsOwn($userId, $record);
    }
}
