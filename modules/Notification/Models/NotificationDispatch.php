<?php

declare(strict_types=1);

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Notification\Database\Factories\NotificationDispatchFactory;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;

/**
 * [L] log row (DEC-48): no database foreign keys; rendered content is a snapshot (BR-NTF-02).
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $branch_id
 * @property string $event_key
 * @property NotificationChannel $channel
 * @property string $recipient_type
 * @property int $recipient_id
 * @property string $recipient_address
 * @property int|null $notification_template_id
 * @property string $locale
 * @property string|null $rendered_subject
 * @property string $rendered_body
 * @property int|null $segments
 * @property string $dedupe_key
 * @property DispatchStatus $status
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property int|null $notification_provider_id
 * @property string|null $provider_message_id
 * @property string|null $cost_units
 * @property string|null $source_type
 * @property int|null $source_id
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, NotificationDeliveryAttempt> $attempts
 */
final class NotificationDispatch extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<NotificationDispatchFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'notification_dispatches';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'event_key',
        'channel',
        'recipient_type',
        'recipient_id',
        'recipient_address',
        'notification_template_id',
        'locale',
        'rendered_subject',
        'rendered_body',
        'segments',
        'dedupe_key',
        'status',
        'scheduled_for',
        'sent_at',
        'delivered_at',
        'notification_provider_id',
        'provider_message_id',
        'cost_units',
        'source_type',
        'source_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'branch_id' => 'integer',
            'channel' => NotificationChannel::class,
            'recipient_id' => 'integer',
            'notification_template_id' => 'integer',
            'segments' => 'integer',
            'status' => DispatchStatus::class,
            'scheduled_for' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'notification_provider_id' => 'integer',
            'cost_units' => 'decimal:4',
            'source_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<NotificationDeliveryAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(NotificationDeliveryAttempt::class, 'notification_dispatch_id')
            ->orderBy('attempt_no');
    }

    protected static function newFactory(): NotificationDispatchFactory
    {
        return NotificationDispatchFactory::new();
    }
}
