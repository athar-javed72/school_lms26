<?php

declare(strict_types=1);

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Notification\Database\Factories\NotificationDeliveryAttemptFactory;
use Modules\Notification\Enums\DeliveryAttemptStatus;

/**
 * [L] log row (DEC-48). request_summary never contains provider secrets.
 *
 * @property int $id
 * @property int $notification_dispatch_id
 * @property int $organization_id
 * @property int $attempt_no
 * @property int|null $notification_provider_id
 * @property array<string, mixed> $request_summary
 * @property string|null $response_code
 * @property string|null $response_body
 * @property DeliveryAttemptStatus $status
 * @property string|null $error
 * @property CarbonImmutable $created_at
 * @property-read NotificationDispatch|null $dispatch
 */
final class NotificationDeliveryAttempt extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<NotificationDeliveryAttemptFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'notification_delivery_attempts';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'notification_dispatch_id',
        'attempt_no',
        'notification_provider_id',
        'request_summary',
        'response_code',
        'response_body',
        'status',
        'error',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'notification_dispatch_id' => 'integer',
            'attempt_no' => 'integer',
            'notification_provider_id' => 'integer',
            'request_summary' => 'array',
            'status' => DeliveryAttemptStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<NotificationDispatch, $this>
     */
    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(NotificationDispatch::class, 'notification_dispatch_id');
    }

    protected static function newFactory(): NotificationDeliveryAttemptFactory
    {
        return NotificationDeliveryAttemptFactory::new();
    }
}
