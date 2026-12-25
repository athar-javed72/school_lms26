<?php

declare(strict_types=1);

namespace Modules\Document\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Document\Database\Factories\DocumentTemplateFactory;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Organization\Models\Institution;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int|null $institution_id
 * @property int $institution_key
 * @property string $document_type
 * @property string $name
 * @property DocumentLocaleMode $locale_mode
 * @property PdfPaperPreset $paper_size
 * @property DocumentOrientation $orientation
 * @property string $view_key
 * @property array<string, mixed> $options
 * @property bool $is_default
 * @property int|null $default_marker
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class DocumentTemplate extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<DocumentTemplateFactory> */
    use HasFactory;

    use HasPublicUlid;
    use SoftDeletes;

    protected $table = 'document_templates';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'document_type',
        'name',
        'locale_mode',
        'paper_size',
        'orientation',
        'view_key',
        'options',
        'is_default',
        'version',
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
            'institution_id' => 'integer',
            'institution_key' => 'integer',
            'locale_mode' => DocumentLocaleMode::class,
            'paper_size' => PdfPaperPreset::class,
            'orientation' => DocumentOrientation::class,
            'options' => 'array',
            'is_default' => 'boolean',
            'default_marker' => 'integer',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'deleted_by' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /**
     * @return HasMany<IssuedDocument, $this>
     */
    public function issuedDocuments(): HasMany
    {
        return $this->hasMany(IssuedDocument::class, 'document_template_id');
    }
}
