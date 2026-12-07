<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Approval\Database\Factories\ApprovalRequestStepFactory;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $approval_request_id
 * @property int $step_order
 * @property string $name
 * @property string $resolver_type
 * @property array<string, mixed> $resolver_config
 * @property ApprovalStepMode $mode
 * @property array<string, mixed>|null $condition
 * @property ApprovalStepStatus $status
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $decided_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ApprovalRequest|null $request
 * @property-read Collection<int, ApprovalStepAssignee> $assignees
 */
final class ApprovalRequestStep extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalRequestStepFactory> */
    use HasFactory;

    protected $table = 'approval_request_steps';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'approval_request_id',
        'step_order',
        'name',
        'resolver_type',
        'resolver_config',
        'mode',
        'condition',
        'status',
        'due_at',
        'decided_at',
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
            'approval_request_id' => 'integer',
            'step_order' => 'integer',
            'resolver_config' => 'array',
            'mode' => ApprovalStepMode::class,
            'condition' => 'array',
            'status' => ApprovalStepStatus::class,
            'due_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'approval_request_id');
    }

    /**
     * @return HasMany<ApprovalStepAssignee, $this>
     */
    public function assignees(): HasMany
    {
        return $this->hasMany(ApprovalStepAssignee::class, 'approval_request_step_id');
    }
}
