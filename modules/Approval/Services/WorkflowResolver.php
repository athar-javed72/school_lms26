<?php

declare(strict_types=1);

namespace Modules\Approval\Services;

use Illuminate\Support\Facades\DB;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Models\ApprovalWorkflowStep;
use Modules\Core\Tenancy\Tenancy;

final class WorkflowResolver
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
    ) {}

    public function resolve(string $requestType, ?int $branchId): ApprovalWorkflow
    {
        Tenancy::current()->requireOrganization();

        if ($branchId !== null) {
            /** @var ApprovalWorkflow|null $branchWorkflow */
            $branchWorkflow = ApprovalWorkflow::query()
                ->where('request_type', $requestType)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->with('steps')
                ->first();

            if ($branchWorkflow !== null) {
                return $branchWorkflow;
            }
        }

        /** @var ApprovalWorkflow|null $orgWorkflow */
        $orgWorkflow = ApprovalWorkflow::query()
            ->where('request_type', $requestType)
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->with('steps')
            ->first();

        if ($orgWorkflow !== null) {
            return $orgWorkflow;
        }

        return $this->seedDefault($requestType);
    }

    private function seedDefault(string $requestType): ApprovalWorkflow
    {
        $definition = $this->types->get($requestType);

        return DB::transaction(function () use ($requestType, $definition): ApprovalWorkflow {
            /** @var ApprovalWorkflow|null $existing */
            $existing = ApprovalWorkflow::query()
                ->where('request_type', $requestType)
                ->whereNull('branch_id')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->load('steps');

                return $existing;
            }

            /** @var ApprovalWorkflow $workflow */
            $workflow = ApprovalWorkflow::query()->create([
                'request_type' => $requestType,
                'branch_id' => null,
                'name' => str_replace('_', ' ', ucfirst($requestType)),
                'version' => 1,
                'is_active' => true,
            ]);

            foreach ($definition->defaultSteps as $index => $step) {
                ApprovalWorkflowStep::query()->create([
                    'approval_workflow_id' => $workflow->id,
                    'step_order' => $index + 1,
                    'name' => (string) $step['name'],
                    'resolver_type' => (string) $step['resolver_type'],
                    'resolver_config' => $step['resolver_config'] ?? [],
                    'mode' => ApprovalStepMode::from((string) ($step['mode'] ?? 'any')),
                    'condition' => $step['condition'] ?? null,
                    'skip_rule' => $step['skip_rule'] ?? null,
                    'sla_hours' => $step['sla_hours'] ?? null,
                    'escalation' => null,
                ]);
            }

            $workflow->load('steps');

            return $workflow;
        });
    }
}
