<?php

declare(strict_types=1);

namespace Modules\Document\Data;

final readonly class DocumentData
{
    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public array $fields,
        public string $titleEn,
        public ?string $titleUr = null,
        public ?string $subjectType = null,
        public ?int $subjectId = null,
        public ?int $institutionId = null,
        public ?int $branchId = null,
        public ?string $holderName = null,
        public ?string $holderNameUr = null,
        public array $extra = [],
    ) {}

    /**
     * Serialize into an immutable JSON-safe snapshot array (BR-DOC-01).
     *
     * @return array{
     *     title_en: string,
     *     title_ur: string|null,
     *     subject_type: string|null,
     *     subject_id: int|null,
     *     institution_id: int|null,
     *     branch_id: int|null,
     *     holder_name: string|null,
     *     holder_name_ur: string|null,
     *     fields: array<string, mixed>,
     *     extra: array<string, mixed>
     * }
     */
    public function toSnapshot(): array
    {
        return [
            'title_en' => $this->titleEn,
            'title_ur' => $this->titleUr,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
            'institution_id' => $this->institutionId,
            'branch_id' => $this->branchId,
            'holder_name' => $this->holderName,
            'holder_name_ur' => $this->holderNameUr,
            'fields' => $this->fields,
            'extra' => $this->extra,
        ];
    }

    /**
     * Reconstruct DocumentData strictly from a persisted content_snapshot array (BR-DOC-01).
     *
     * @param  array<string, mixed>  $snapshot
     */
    public static function fromSnapshot(array $snapshot): self
    {
        $fields = is_array($snapshot['fields'] ?? null) ? $snapshot['fields'] : [];
        $extra = is_array($snapshot['extra'] ?? null) ? $snapshot['extra'] : [];

        return new self(
            fields: $fields,
            titleEn: is_string($snapshot['title_en'] ?? null) ? $snapshot['title_en'] : '',
            titleUr: is_string($snapshot['title_ur'] ?? null) ? $snapshot['title_ur'] : null,
            subjectType: is_string($snapshot['subject_type'] ?? null) ? $snapshot['subject_type'] : null,
            subjectId: is_numeric($snapshot['subject_id'] ?? null) ? (int) $snapshot['subject_id'] : null,
            institutionId: is_numeric($snapshot['institution_id'] ?? null) ? (int) $snapshot['institution_id'] : null,
            branchId: is_numeric($snapshot['branch_id'] ?? null) ? (int) $snapshot['branch_id'] : null,
            holderName: is_string($snapshot['holder_name'] ?? null) ? $snapshot['holder_name'] : null,
            holderNameUr: is_string($snapshot['holder_name_ur'] ?? null) ? $snapshot['holder_name_ur'] : null,
            extra: $extra,
        );
    }
}
