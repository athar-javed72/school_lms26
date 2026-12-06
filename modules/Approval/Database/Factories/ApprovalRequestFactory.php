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
        return [
            'branch_id' => null,
            'request_no' => 'APR-'.fake()->unique()->numerify('2026-#####'),
            'request_type' => 'period_unlock',
            'approval_workflow_id' => ApprovalWorkflow::factory(),
            'workflow_version' => 1,
            'requester_user_id' => User::factory(),
            'subject_type' => null,
            'subject_id' => null,
            'subject_version' => null,
            'title' => 'Period unlock request',
            'description' => null,
            'payload' => ['module' => 'attendance', 'duration_days' => 1, 'reason' => 'Correction'],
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
