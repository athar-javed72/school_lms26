<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Approval\Database\Factories\ApprovalStepAssigneeFactory;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $approval_request_step_id
 * @property int $user_id
 * @property ApprovalAssigneeStatus $status
 * @property int|null $via_delegation_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ApprovalRequestStep|null $step
 * @property-read User|null $user
 * @property-read ApprovalDelegation|null $delegation
 */
final class ApprovalStepAssignee extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalStepAssigneeFactory> */
    use HasFactory;

    protected $table = 'approval_step_assignees';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'approval_request_step_id',
        'user_id',
        'status',
        'via_delegation_id',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'approval_request_step_id' => 'integer',
            'user_id' => 'integer',
            'status' => ApprovalAssigneeStatus::class,
            'via_delegation_id' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApprovalRequestStep, $this>
     */
    public function step(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequestStep::class, 'approval_request_step_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<ApprovalDelegation, $this>
     */
    public function delegation(): BelongsTo
    {
        return $this->belongsTo(ApprovalDelegation::class, 'via_delegation_id');
    }
}
