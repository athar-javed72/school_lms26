<?php

declare(strict_types=1);

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Notification\Database\Factories\NotificationRuleFactory;

/**
 * Organization override of a registry default rule (DEC-244).
 *
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $event_key
 * @property list<string> $channels
 * @property list<string|array<string, mixed>> $recipient_resolvers
 * @property bool $is_enabled
 * @property bool $is_critical
 * @property bool $quiet_hours_exempt
 * @property array<string, mixed>|null $conditions
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class NotificationRule extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<NotificationRuleFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'notification_rules';

    protected string $auditModule = 'notification';

    protected string $auditResource = 'rule';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'event_key',
        'channels',
        'recipient_resolvers',
        'is_enabled',
        'is_critical',
        'quiet_hours_exempt',
        'conditions',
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
            'channels' => 'array',
            'recipient_resolvers' => 'array',
            'is_enabled' => 'boolean',
            'is_critical' => 'boolean',
            'quiet_hours_exempt' => 'boolean',
            'conditions' => 'array',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function newFactory(): NotificationRuleFactory
    {
        return NotificationRuleFactory::new();
    }
}
