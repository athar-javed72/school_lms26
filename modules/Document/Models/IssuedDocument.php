<?php

declare(strict_types=1);

namespace Modules\Document\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Document\Database\Factories\IssuedDocumentFactory;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Identity\Models\User;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $branch_id
 * @property string $document_type
 * @property int $document_template_id
 * @property int $template_version
 * @property string $serial_no
 * @property string $verification_code
 * @property string $subject_type
 * @property int $subject_id
 * @property array<string, mixed> $content_snapshot
 * @property int $stored_file_id
 * @property int $issued_by
 * @property CarbonImmutable $issued_at
 * @property int $reprint_count
 * @property IssuedDocumentStatus $status
 * @property int|null $superseded_by_id
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_reason
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class IssuedDocument extends Model
{
    use BelongsToBranch;
    use BelongsToOrganization;

    /** @use HasFactory<IssuedDocumentFactory> */
    use HasFactory;

    use HasPublicUlid;

    /** @var list<string> */
    private const IMMUTABLE_ATTRIBUTES = [
        'document_type',
        'document_template_id',
        'template_version',
        'serial_no',
        'verification_code',
        'subject_type',
        'subject_id',
        'content_snapshot',
        'stored_file_id',
        'issued_by',
        'issued_at',
    ];

    protected $table = 'issued_documents';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'document_type',
        'document_template_id',
        'template_version',
        'serial_no',
        'verification_code',
        'subject_type',
        'subject_id',
        'content_snapshot',
        'stored_file_id',
        'issued_by',
        'issued_at',
        'reprint_count',
        'status',
        'superseded_by_id',
        'revoked_at',
        'revoked_reason',
        'created_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        self::updating(static function (self $document): void {
            foreach (self::IMMUTABLE_ATTRIBUTES as $attribute) {
                if ($document->isDirty($attribute)) {
                    throw new DomainRuleViolation(
                        errorCode: 'document.snapshot_immutable',
                        translationKey: 'document::errors.snapshot_immutable',
                    );
                }
            }
        });

        self::deleting(static function (): void {
            throw new DomainRuleViolation(
                errorCode: 'document.issued_delete_forbidden',
                translationKey: 'document::errors.issued_delete_forbidden',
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
            'document_template_id' => 'integer',
            'template_version' => 'integer',
            'subject_id' => 'integer',
            'content_snapshot' => 'array',
            'stored_file_id' => 'integer',
            'issued_by' => 'integer',
            'issued_at' => 'immutable_datetime',
            'reprint_count' => 'integer',
            'status' => IssuedDocumentStatus::class,
            'superseded_by_id' => 'integer',
            'revoked_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DocumentTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function storedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function maskedVerificationCode(): string
    {
        $code = $this->verification_code;
        if (strlen($code) <= 4) {
            return str_repeat('•', strlen($code));
        }

        return substr($code, 0, 2).str_repeat('•', strlen($code) - 4).substr($code, -2);
    }

    public function holderName(): string
    {
        $snapshot = $this->content_snapshot;
        if (is_string($snapshot['holder_name'] ?? null) && $snapshot['holder_name'] !== '') {
            return $snapshot['holder_name'];
        }

        return '—';
    }
}
