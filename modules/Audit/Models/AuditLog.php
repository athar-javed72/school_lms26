<?php

declare(strict_types=1);

namespace Modules\Audit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * @property int $id
 * @property string|null $uuid
 * @property int|null $organization_id
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property int|null $impersonator_user_id
 * @property string $action
 * @property string $module
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property string|null $auditable_uuid
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property string|null $reason
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $correlation_id
 * @property CarbonImmutable $created_at
 */
final class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'uuid',
        'branch_id',
        'user_id',
        'impersonator_user_id',
        'action',
        'module',
        'auditable_type',
        'auditable_id',
        'auditable_uuid',
        'old_values',
        'new_values',
        'reason',
        'ip_address',
        'user_agent',
        'correlation_id',
        'created_at',
    ];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new DomainRuleViolation(
                errorCode: 'audit.append_only',
                translationKey: 'audit::errors.append_only',
            );
        });

        self::deleting(static function (): never {
            throw new DomainRuleViolation(
                errorCode: 'audit.append_only',
                translationKey: 'audit::errors.append_only',
            );
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'branch_id' => 'integer',
            'user_id' => 'integer',
            'impersonator_user_id' => 'integer',
            'auditable_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
