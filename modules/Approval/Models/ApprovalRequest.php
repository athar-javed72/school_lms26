<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Approval\Database\Factories\ApprovalRequestFactory;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int|null $branch_id
 * @property string $request_no
 * @property string $request_type
 * @property int $approval_workflow_id
 * @property int $workflow_version
 * @property int $requester_user_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_version
 * @property string $title
 * @property string|null $description
 * @property array<string, mixed> $payload
 * @property ApprovalRequestStatus $status
 * @property int|null $current_step_order
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $applied_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property string|null $apply_error
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ApprovalWorkflow|null $workflow
 * @property-read User|null $requester
 * @property-read Collection<int, ApprovalRequestStep> $steps
 * @property-read Collection<int, ApprovalAction> $actions
 */
final class ApprovalRequest extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalRequestFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'approval_requests';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'request_no',
        'request_type',
        'approval_workflow_id',
        'workflow_version',
        'requester_user_id',
        'subject_type',
        'subject_id',
        'subject_version',
        'title',
        'description',
        'payload',
        'status',
        'current_step_order',
        'submitted_at',
        'decided_at',
        'applied_at',
        'withdrawn_at',
        'apply_error',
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
            'branch_id' => 'integer',
            'approval_workflow_id' => 'integer',
            'workflow_version' => 'integer',
            'requester_user_id' => 'integer',
            'subject_id' => 'integer',
            'payload' => 'array',
            'status' => ApprovalRequestStatus::class,
            'current_step_order' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApprovalWorkflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'approval_workflow_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<ApprovalRequestStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRequestStep::class, 'approval_request_id')
            ->orderBy('step_order');
    }

    /**
     * @return HasMany<ApprovalAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class, 'approval_request_id')
            ->orderBy('created_at');
    }

    protected static function newFactory(): ApprovalRequestFactory
    {
        return ApprovalRequestFactory::new();
    }
}
