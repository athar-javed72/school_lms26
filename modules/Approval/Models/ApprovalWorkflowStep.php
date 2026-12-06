<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Approval\Database\Factories\ApprovalWorkflowStepFactory;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $approval_workflow_id
 * @property int $step_order
 * @property string $name
 * @property string $resolver_type
 * @property array<string, mixed> $resolver_config
 * @property ApprovalStepMode $mode
 * @property array<string, mixed>|null $condition
 * @property array<string, mixed>|null $skip_rule
 * @property int|null $sla_hours
 * @property array<string, mixed>|null $escalation
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ApprovalWorkflow|null $workflow
 */
final class ApprovalWorkflowStep extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalWorkflowStepFactory> */
    use HasFactory;

    protected $table = 'approval_workflow_steps';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'approval_workflow_id',
        'step_order',
        'name',
        'resolver_type',
        'resolver_config',
        'mode',
        'condition',
        'skip_rule',
        'sla_hours',
        'escalation',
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
            'approval_workflow_id' => 'integer',
            'step_order' => 'integer',
            'resolver_config' => 'array',
            'mode' => ApprovalStepMode::class,
            'condition' => 'array',
            'skip_rule' => 'array',
            'sla_hours' => 'integer',
            'escalation' => 'array',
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
}
