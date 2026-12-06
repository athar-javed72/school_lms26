<?php

declare(strict_types=1);

namespace Modules\Settings\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Settings\Database\Factories\TranslationOverrideFactory;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $locale
 * @property string $translation_key
 * @property string $value
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class TranslationOverride extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<TranslationOverrideFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'translation_overrides';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'locale',
        'translation_key',
        'value',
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
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
