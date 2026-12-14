<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Models\ApprovalWorkflowStep;

/**
 * @extends Factory<ApprovalWorkflowStep>
 */
final class ApprovalWorkflowStepFactory extends Factory
{
    protected $model = ApprovalWorkflowStep::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approval_workflow_id' => ApprovalWorkflow::factory(),
            'step_order' => 1,
            'name' => 'Principal',
            'resolver_type' => 'principal_of_branch',
            'resolver_config' => [],
            'mode' => ApprovalStepMode::Any,
            'condition' => null,
            'skip_rule' => null,
            'sla_hours' => null,
            'escalation' => null,
        ];
    }
}
