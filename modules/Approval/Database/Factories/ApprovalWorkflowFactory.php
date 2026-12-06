<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Models\ApprovalWorkflow;

/**
 * @extends Factory<ApprovalWorkflow>
 */
final class ApprovalWorkflowFactory extends Factory
{
    protected $model = ApprovalWorkflow::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_type' => 'period_unlock',
            'branch_id' => null,
            'name' => 'Period unlock',
            'version' => 1,
            'is_active' => true,
        ];
    }

    public function forType(string $type): self
    {
        return $this->state(fn (): array => [
            'request_type' => $type,
            'name' => str_replace('_', ' ', ucfirst($type)),
        ]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function forBranch(int $branchId): self
    {
        return $this->state(fn (): array => ['branch_id' => $branchId]);
    }
}
