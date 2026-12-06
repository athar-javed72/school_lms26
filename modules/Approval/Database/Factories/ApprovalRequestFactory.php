<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Identity\Models\User;

/**
 * @extends Factory<ApprovalRequest>
 */
final class ApprovalRequestFactory extends Factory
{
    protected $model = ApprovalRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = 'test_'.fake()->unique()->bothify('????_##');

        return [
            'branch_id' => null,
            'request_no' => 'APR-'.fake()->unique()->numerify('2026-#####'),
            'request_type' => $type,
            'approval_workflow_id' => ApprovalWorkflow::factory()->state([
                'request_type' => $type,
                'name' => 'Workflow '.$type,
            ]),
            'workflow_version' => 1,
            'requester_user_id' => User::factory(),
            'subject_type' => null,
            'subject_id' => null,
            'subject_version' => null,
            'title' => 'Approval request',
            'description' => null,
            'payload' => ['note' => 'Factory payload', 'amount' => 100],
            'status' => ApprovalRequestStatus::Pending,
            'current_step_order' => 1,
            'submitted_at' => now(),
            'decided_at' => null,
            'applied_at' => null,
            'withdrawn_at' => null,
            'apply_error' => null,
        ];
    }

    public function pending(): self
    {
        return $this->state(fn (): array => [
            'status' => ApprovalRequestStatus::Pending,
            'submitted_at' => now(),
        ]);
    }

    public function returned(): self
    {
        return $this->state(fn (): array => [
            'status' => ApprovalRequestStatus::Returned,
            'decided_at' => now(),
        ]);
    }

    public function approved(): self
    {
        return $this->state(fn (): array => [
            'status' => ApprovalRequestStatus::Approved,
            'decided_at' => now(),
            'applied_at' => now(),
        ]);
    }
}
