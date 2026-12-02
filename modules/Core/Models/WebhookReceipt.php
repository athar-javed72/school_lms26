<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Enums\WebhookReceiptStatus;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int $organization_key
 * @property string $provider
 * @property string $endpoint
 * @property string|null $external_id
 * @property string|null $device_serial
 * @property array<string, mixed> $headers
 * @property string $payload
 * @property bool|null $signature_valid
 * @property WebhookReceiptStatus $status
 * @property int $attempts
 * @property CarbonImmutable|null $processed_at
 * @property string|null $error
 * @property CarbonImmutable $created_at
 */
final class WebhookReceipt extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'webhook_receipts';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'provider',
        'endpoint',
        'external_id',
        'device_serial',
        'headers',
        'payload',
        'signature_valid',
        'status',
        'attempts',
        'processed_at',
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
            'organization_key' => 'integer',
            'headers' => 'array',
            'signature_valid' => 'boolean',
            'status' => WebhookReceiptStatus::class,
            'attempts' => 'integer',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
