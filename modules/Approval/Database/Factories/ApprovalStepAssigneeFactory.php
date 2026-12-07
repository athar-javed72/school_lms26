<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Identity\Models\User;

/**
 * @extends Factory<ApprovalStepAssignee>
 */
final class ApprovalStepAssigneeFactory extends Factory
{
    protected $model = ApprovalStepAssignee::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approval_request_step_id' => ApprovalRequestStep::factory(),
            'user_id' => User::factory(),
            'status' => ApprovalAssigneeStatus::Pending,
            'via_delegation_id' => null,
        ];
    }
}
