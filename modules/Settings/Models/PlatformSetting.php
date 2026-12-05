<?php

declare(strict_types=1);

namespace Modules\Settings\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Settings\Casts\JsonValueCast;

/**
 * @property int $id
 * @property string $setting_key
 * @property mixed $value
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PlatformSetting extends Model
{
    protected $table = 'platform_settings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'setting_key',
        'value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => JsonValueCast::class,
        ];
    }
}
