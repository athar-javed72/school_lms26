<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Approval\Database\Factories\ApprovalWorkflowFactory;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $request_type
 * @property int|null $branch_id
 * @property int $branch_key
 * @property string $name
 * @property int $version
 * @property bool $is_active
 * @property int|null $active_marker
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Collection<int, ApprovalWorkflowStep> $steps
 */
final class ApprovalWorkflow extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalWorkflowFactory> */
    use HasFactory;

    use HasPublicUlid;
    use SoftDeletes;

    protected $table = 'approval_workflows';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'request_type',
        'branch_id',
        'name',
        'version',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'branch_id' => 'integer',
            'branch_key' => 'integer',
            'version' => 'integer',
            'is_active' => 'boolean',
            'active_marker' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'deleted_by' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<ApprovalWorkflowStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalWorkflowStep::class, 'approval_workflow_id')
            ->orderBy('step_order');
    }

    protected static function newFactory(): ApprovalWorkflowFactory
    {
        return ApprovalWorkflowFactory::new();
    }
}
