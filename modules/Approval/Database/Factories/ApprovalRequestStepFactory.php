<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;

/**
 * @extends Factory<ApprovalRequestStep>
 */
final class ApprovalRequestStepFactory extends Factory
{
    protected $model = ApprovalRequestStep::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approval_request_id' => ApprovalRequest::factory(),
            'step_order' => 1,
            'name' => 'Principal',
            'resolver_type' => 'principal_of_branch',
            'resolver_config' => [],
            'mode' => ApprovalStepMode::Any,
            'condition' => null,
            'status' => ApprovalStepStatus::Pending,
            'due_at' => null,
            'decided_at' => null,
        ];
    }
}
