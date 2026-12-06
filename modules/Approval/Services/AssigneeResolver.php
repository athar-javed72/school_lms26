<?php

declare(strict_types=1);

namespace Modules\Approval\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Resolvers\PrincipalOfBranch;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Identity\Models\User;

final class AssigneeResolver
{
    public function __construct(
        private readonly ApproverResolverRegistry $resolvers,
        private readonly SeparationOfDuties $sod,
        private readonly ApprovalTypeRegistry $types,
        private readonly DelegationLookup $delegations,
    ) {}

    /**
     * Resolve and persist assignees for a step. Escalates when empty (BR-APR-04).
     *
     * @return ApprovalRequestStep The step that is now pending (may differ after escalation)
     */
    public function activateStep(ApprovalRequest $request, ApprovalRequestStep $step): ApprovalRequestStep
    {
        $current = $step;

        while (true) {
            $users = $this->resolveEligibleUsers($request, $current);

            if ($users !== []) {
                $this->writeAssignees($request, $current, $users);
                $current->status = ApprovalStepStatus::Pending;
                $current->save();
                $request->current_step_order = $current->step_order;
                $request->save();

                return $current;
            }

            $current->status = ApprovalStepStatus::Escalated;
            $current->decided_at = now()->toImmutable();
            $current->save();

            $next = $request->steps()
                ->where('step_order', '>', $current->step_order)
                ->where('status', '!=', ApprovalStepStatus::Skipped->value)
                ->orderBy('step_order')
                ->first();

            if ($next instanceof ApprovalRequestStep) {
                $current = $next;

                continue;
            }

            // Last step empty → escalate to principal (BR-APR-04)
            $principalUsers = app(PrincipalOfBranch::class)->resolve($request, $current);
            $filtered = $this->filterUsers($request, $principalUsers);

            if ($filtered === []) {
                throw new \Modules\Core\Exceptions\DomainRuleViolation(
                    errorCode: 'approval.no_assignees',
                    translationKey: 'approval::errors.no_assignees',
                );
            }

            $escalationStep = ApprovalRequestStep::query()->create([
                'approval_request_id' => $request->id,
                'step_order' => ((int) $request->steps()->max('step_order')) + 1,
                'name' => 'Principal (escalation)',
                'resolver_type' => 'principal_of_branch',
                'resolver_config' => [],
                'mode' => $current->mode,
                'condition' => null,
                'status' => ApprovalStepStatus::Pending,
            ]);

            $this->writeAssignees($request, $escalationStep, $filtered);
            $request->current_step_order = $escalationStep->step_order;
            $request->save();

            return $escalationStep;
        }
    }

    /**
     * @return list<User>
     */
    public function resolveEligibleUsers(ApprovalRequest $request, ApprovalRequestStep $step): array
    {
        $resolver = $this->resolvers->get($step->resolver_type);
        $users = $resolver->resolve($request, $step);

        return $this->filterUsers($request, $users);
    }

    /**
     * @param  list<User>  $users
     * @return list<User>
     */
    private function filterUsers(ApprovalRequest $request, array $users): array
    {
        $requesterId = (int) $request->requester_user_id;
        $sodRules = $this->types->has($request->request_type)
            ? $this->types->get($request->request_type)->sodRules
            : [];

        $filtered = [];
        $seen = [];

        foreach ($users as $user) {
            $id = (int) $user->id;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;

            // BR-APR-01: no self-approval
            if ($id === $requesterId) {
                continue;
            }

            if (! $this->passesSod($user, $request, $sodRules)) {
                continue;
            }

            $filtered[] = $user;
        }

        return $filtered;
    }

    /**
     * @param  list<string>  $rules
     */
    private function passesSod(User $user, ApprovalRequest $request, array $rules): bool
    {
        $context = [
            'requester_user_id' => (int) $request->requester_user_id,
            'request_type' => $request->request_type,
            'approval_request_id' => (int) $request->id,
        ];

        foreach ($rules as $ruleId) {
            if (! $this->sod->has($ruleId)) {
                continue;
            }

            try {
                $this->sod->assert($ruleId, $user, $context);
            } catch (\Modules\Core\Exceptions\DomainRuleViolation) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<User>  $users
     */
    private function writeAssignees(ApprovalRequest $request, ApprovalRequestStep $step, array $users): void
    {
        foreach ($users as $user) {
            ApprovalStepAssignee::query()->create([
                'approval_request_step_id' => $step->id,
                'user_id' => $user->id,
                'status' => ApprovalAssigneeStatus::Pending,
                'via_delegation_id' => null,
            ]);

            $this->addActiveDelegatesAsAssignees($request, $step, (int) $user->id);
        }
    }

    private function addActiveDelegatesAsAssignees(ApprovalRequest $request, ApprovalRequestStep $step, int $delegatorUserId): void
    {
        $date = now()->toImmutable();
        $active = \Modules\Approval\Models\ApprovalDelegation::query()
            ->where('delegator_user_id', $delegatorUserId)
            ->whereNull('revoked_at')
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->whereDate('ends_on', '>=', $date->toDateString())
            ->get();

        foreach ($active as $delegation) {
            if (! $delegation->coversType($request->request_type)) {
                continue;
            }

            $exists = ApprovalStepAssignee::query()
                ->where('approval_request_step_id', $step->id)
                ->where('user_id', $delegation->delegate_user_id)
                ->exists();

            if ($exists) {
                continue;
            }

            ApprovalStepAssignee::query()->create([
                'approval_request_step_id' => $step->id,
                'user_id' => $delegation->delegate_user_id,
                'status' => ApprovalAssigneeStatus::Pending,
                'via_delegation_id' => $delegation->id,
            ]);
        }
    }

    public function isBlockedBySod(Authenticatable $actor, ApprovalRequest $request): ?string
    {
        $sodRules = $this->types->has($request->request_type)
            ? $this->types->get($request->request_type)->sodRules
            : [];

        $context = [
            'requester_user_id' => (int) $request->requester_user_id,
            'request_type' => $request->request_type,
            'approval_request_id' => (int) $request->id,
        ];

        $actorId = is_numeric($actor->getAuthIdentifier()) ? (int) $actor->getAuthIdentifier() : 0;
        if ($actorId === (int) $request->requester_user_id) {
            return 'BR-APR-01';
        }

        foreach ($sodRules as $ruleId) {
            if (! $this->sod->has($ruleId)) {
                continue;
            }

            try {
                $this->sod->assert($ruleId, $actor, $context);
            } catch (\Modules\Core\Exceptions\DomainRuleViolation) {
                return $ruleId;
            }
        }

        return null;
    }
}
