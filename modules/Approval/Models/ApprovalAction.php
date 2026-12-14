<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Approval\Database\Factories\ApprovalActionFactory;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $approval_request_id
 * @property int|null $approval_request_step_id
 * @property int $user_id
 * @property int|null $on_behalf_of_user_id
 * @property ApprovalActionType $action
 * @property string|null $comment
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ApprovalRequest|null $request
 * @property-read User|null $actor
 * @property-read User|null $onBehalfOf
 */
final class ApprovalAction extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalActionFactory> */
    use HasFactory;

    protected $table = 'approval_actions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'approval_request_id',
        'approval_request_step_id',
        'user_id',
        'on_behalf_of_user_id',
        'action',
        'comment',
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
            'approval_request_step_id' => 'integer',
            'user_id' => 'integer',
            'on_behalf_of_user_id' => 'integer',
            'action' => ApprovalActionType::class,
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
     * @return BelongsTo<ApprovalRequestStep, $this>
     */
    public function step(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequestStep::class, 'approval_request_step_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_user_id');
    }
}
