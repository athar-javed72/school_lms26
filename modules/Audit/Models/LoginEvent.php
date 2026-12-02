<?php

declare(strict_types=1);

namespace Modules\Audit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int|null $user_id
 * @property string $identifier_masked
 * @property LoginEventType $event
 * @property string|null $portal
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable $created_at
 */
final class LoginEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'login_events';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'user_id',
        'identifier_masked',
        'event',
        'portal',
        'ip_address',
        'user_agent',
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
            'user_id' => 'integer',
            'event' => LoginEventType::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
