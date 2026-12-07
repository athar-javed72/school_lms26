<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Models\ApprovalAction;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Identity\Models\User;

/**
 * @extends Factory<ApprovalAction>
 */
final class ApprovalActionFactory extends Factory
{
    protected $model = ApprovalAction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approval_request_id' => ApprovalRequest::factory(),
            'approval_request_step_id' => null,
            'user_id' => User::factory(),
            'on_behalf_of_user_id' => null,
            'action' => ApprovalActionType::Submitted,
            'comment' => null,
        ];
    }
}
