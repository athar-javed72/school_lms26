<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Models\ApprovalWorkflowStep;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\ApproverResolverRegistry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class SaveWorkflowVersion
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly ApproverResolverRegistry $resolvers,
    ) {}

    /**
     * @param  list<array{
     *     name: string,
     *     resolver_type: string,
     *     resolver_config?: array<string, mixed>,
     *     mode?: string,
     *     condition?: array<string, mixed>|null
     * }>  $steps
     */
    public function execute(
        User $actor,
        string $requestType,
        array $steps,
        ?int $branchId = null,
        ?string $name = null,
    ): ApprovalWorkflow {
        if (! $this->types->has($requestType)) {
            throw new DomainRuleViolation(
                errorCode: 'approval.unknown_type',
                translationKey: 'approval::errors.unknown_type',
            );
        }

        if ($steps === []) {
            throw new DomainRuleViolation(
                errorCode: 'approval.workflow_steps_required',
                translationKey: 'approval::errors.workflow_steps_required',
            );
        }

        foreach ($steps as $step) {
            $resolverType = (string) $step['resolver_type'];
            if (! $this->resolvers->has($resolverType)) {
                throw new DomainRuleViolation(
                    errorCode: 'approval.resolver_unregistered',
                    translationKey: 'approval::errors.resolver_unregistered',
                    context: ['resolver' => $resolverType],
                );
            }
        }

        return DB::transaction(function () use ($actor, $requestType, $steps, $branchId, $name): ApprovalWorkflow {
            $query = ApprovalWorkflow::query()
                ->where('request_type', $requestType)
                ->where('is_active', true);

            if ($branchId === null) {
                $query->whereNull('branch_id');
            } else {
                $query->where('branch_id', $branchId);
            }

            /** @var ApprovalWorkflow|null $current */
            $current = $query->lockForUpdate()->first();
            $nextVersion = $current !== null ? ((int) $current->version) + 1 : 1;

            if ($current !== null) {
                $current->is_active = false;
                $current->updated_by = $actor->id;
                $current->save();
            }

            /** @var ApprovalWorkflow $workflow */
            $workflow = ApprovalWorkflow::query()->create([
                'request_type' => $requestType,
                'branch_id' => $branchId,
                'name' => $name ?? ($current !== null ? $current->name : str_replace('_', ' ', ucfirst($requestType))),
                'version' => $nextVersion,
                'is_active' => true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach ($steps as $index => $step) {
                ApprovalWorkflowStep::query()->create([
                    'approval_workflow_id' => $workflow->id,
                    'step_order' => $index + 1,
                    'name' => (string) $step['name'],
                    'resolver_type' => (string) $step['resolver_type'],
                    'resolver_config' => $step['resolver_config'] ?? [],
                    'mode' => ApprovalStepMode::from((string) ($step['mode'] ?? 'any')),
                    'condition' => $step['condition'] ?? null,
                    'skip_rule' => null,
                    'sla_hours' => null,
                    'escalation' => null,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            }

            return $workflow->load('steps');
        });
    }
}
