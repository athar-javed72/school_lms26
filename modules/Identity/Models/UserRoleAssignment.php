<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Database\Factories\UserRoleAssignmentFactory;
use Modules\Organization\Models\Organization;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $user_id
 * @property int $role_id
 * @property ScopeType $scope_type
 * @property int|null $scope_id
 * @property VisibilityLevel|null $visibility
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int $assigned_by
 * @property string|null $reason
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class UserRoleAssignment extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<UserRoleAssignmentFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'user_role_assignments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'role_id',
        'scope_type',
        'scope_id',
        'visibility',
        'starts_on',
        'ends_on',
        'assigned_by',
        'reason',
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
            'user_id' => 'integer',
            'role_id' => 'integer',
            'scope_type' => ScopeType::class,
            'scope_id' => 'integer',
            'visibility' => VisibilityLevel::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'assigned_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function isActiveOn(CarbonImmutable $date): bool
    {
        $day = $date->startOfDay();

        if ($this->starts_on->startOfDay()->gt($day)) {
            return false;
        }

        return $this->ends_on === null || $this->ends_on->startOfDay()->gte($day);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
