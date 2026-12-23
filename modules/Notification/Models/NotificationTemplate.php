<?php

declare(strict_types=1);

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Notification\Database\Factories\NotificationTemplateFactory;
use Modules\Notification\Enums\NotificationChannel;

/**
 * Organization customization of a registry template (DEC-244). Absence of a row means the code default applies.
 *
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $event_key
 * @property NotificationChannel $channel
 * @property string $locale
 * @property int|null $institution_id
 * @property int $institution_key
 * @property string|null $subject
 * @property string $body
 * @property string|null $provider_template_ref
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class NotificationTemplate extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<NotificationTemplateFactory> */
    use HasFactory;

    use HasPublicUlid;
    use SoftDeletes;

    protected $table = 'notification_templates';

    protected string $auditModule = 'notification';

    protected string $auditResource = 'template';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'event_key',
        'channel',
        'locale',
        'institution_id',
        'subject',
        'body',
        'provider_template_ref',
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
            'channel' => NotificationChannel::class,
            'institution_id' => 'integer',
            'institution_key' => 'integer',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'deleted_by' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): NotificationTemplateFactory
    {
        return NotificationTemplateFactory::new();
    }
}
