<?php

declare(strict_types=1);

namespace Modules\Document\Data;

final readonly class TemplateBrandingData
{
    /**
     * @param  list<array{label_en: string, label_ur: string|null, image_data_uri: string|null}>  $signatures
     */
    public function __construct(
        public string $institutionNameEn,
        public ?string $institutionNameUr,
        public ?string $branchAddress,
        public ?string $branchPhone,
        public string $headerBandColor,
        public ?string $logoDataUri,
        public array $signatures,
        public ?string $headerSubtitleEn = null,
        public ?string $headerSubtitleUr = null,
        public ?string $footerNoteEn = null,
        public ?string $footerNoteUr = null,
    ) {}

    /**
     * Serialize branding metadata without duplicating large binary data URIs if needed, or full snapshot.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'institution_name_en' => $this->institutionNameEn,
            'institution_name_ur' => $this->institutionNameUr,
            'branch_address' => $this->branchAddress,
            'branch_phone' => $this->branchPhone,
            'header_band_color' => $this->headerBandColor,
            'logo_data_uri' => $this->logoDataUri,
            'signatures' => $this->signatures,
            'header_subtitle_en' => $this->headerSubtitleEn,
            'header_subtitle_ur' => $this->headerSubtitleUr,
            'footer_note_en' => $this->footerNoteEn,
            'footer_note_ur' => $this->footerNoteUr,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var list<array{label_en: string, label_ur: string|null, image_data_uri: string|null}> $signatures */
        $signatures = is_array($data['signatures'] ?? null) ? array_values($data['signatures']) : [];

        return new self(
            institutionNameEn: is_string($data['institution_name_en'] ?? null) ? $data['institution_name_en'] : '',
            institutionNameUr: is_string($data['institution_name_ur'] ?? null) ? $data['institution_name_ur'] : null,
            branchAddress: is_string($data['branch_address'] ?? null) ? $data['branch_address'] : null,
            branchPhone: is_string($data['branch_phone'] ?? null) ? $data['branch_phone'] : null,
            headerBandColor: is_string($data['header_band_color'] ?? null) ? $data['header_band_color'] : '#283E5D',
            logoDataUri: is_string($data['logo_data_uri'] ?? null) ? $data['logo_data_uri'] : null,
            signatures: $signatures,
            headerSubtitleEn: is_string($data['header_subtitle_en'] ?? null) ? $data['header_subtitle_en'] : null,
            headerSubtitleUr: is_string($data['header_subtitle_ur'] ?? null) ? $data['header_subtitle_ur'] : null,
            footerNoteEn: is_string($data['footer_note_en'] ?? null) ? $data['footer_note_en'] : null,
            footerNoteUr: is_string($data['footer_note_ur'] ?? null) ? $data['footer_note_ur'] : null,
        );
    }
}
