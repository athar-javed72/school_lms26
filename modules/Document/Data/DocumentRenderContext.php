<?php

declare(strict_types=1);

namespace Modules\Document\Data;

use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;

/**
 * Pre-resolved template, branding, logo, signature, CSS, timezone, and verification base URL
 * cached once per batch so chunk workers compose documents with zero per-document DB or disk reads.
 */
final readonly class DocumentRenderContext
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $documentTypeKey,
        public ?int $templateId,
        public int $templateVersion,
        public string $viewKey,
        public DocumentLocaleMode $localeMode,
        public DocumentOrientation $orientation,
        public PdfPaperPreset $paperPreset,
        public TemplateBrandingData $branding,
        public array $options,
        public string $timezone,
        public string $printedByName,
        public ?string $verifyBaseUrl,
        public string $inlineCss,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'document_type_key' => $this->documentTypeKey,
            'template_id' => $this->templateId,
            'template_version' => $this->templateVersion,
            'view_key' => $this->viewKey,
            'locale_mode' => $this->localeMode->value,
            'orientation' => $this->orientation->value,
            'paper_preset' => $this->paperPreset->value,
            'branding' => [
                'institution_name_en' => $this->branding->institutionNameEn,
                'institution_name_ur' => $this->branding->institutionNameUr,
                'branch_address' => $this->branding->branchAddress,
                'branch_phone' => $this->branding->branchPhone,
                'header_band_color' => $this->branding->headerBandColor,
                'logo_data_uri' => $this->branding->logoDataUri,
                'signatures' => $this->branding->signatures,
                'header_subtitle_en' => $this->branding->headerSubtitleEn,
                'header_subtitle_ur' => $this->branding->headerSubtitleUr,
                'footer_note_en' => $this->branding->footerNoteEn,
                'footer_note_ur' => $this->branding->footerNoteUr,
            ],
            'options' => $this->options,
            'timezone' => $this->timezone,
            'printed_by_name' => $this->printedByName,
            'verify_base_url' => $this->verifyBaseUrl,
            'inline_css' => $this->inlineCss,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        /** @var array<string, mixed> $brandingData */
        $brandingData = is_array($data['branding'] ?? null) ? $data['branding'] : [];
        /** @var list<array{label_en: string, label_ur: string|null, image_data_uri: string|null}> $signatures */
        $signatures = is_array($brandingData['signatures'] ?? null) ? $brandingData['signatures'] : [];
        /** @var array<string, mixed> $options */
        $options = is_array($data['options'] ?? null) ? $data['options'] : [];

        return new self(
            documentTypeKey: (string) $data['document_type_key'],
            templateId: isset($data['template_id']) && is_numeric($data['template_id']) ? (int) $data['template_id'] : null,
            templateVersion: isset($data['template_version']) && is_numeric($data['template_version']) ? (int) $data['template_version'] : 1,
            viewKey: (string) $data['view_key'],
            localeMode: DocumentLocaleMode::from((string) $data['locale_mode']),
            orientation: DocumentOrientation::from((string) $data['orientation']),
            paperPreset: PdfPaperPreset::from((string) $data['paper_preset']),
            branding: new TemplateBrandingData(
                institutionNameEn: (string) ($brandingData['institution_name_en'] ?? ''),
                institutionNameUr: is_string($brandingData['institution_name_ur'] ?? null) ? $brandingData['institution_name_ur'] : null,
                branchAddress: is_string($brandingData['branch_address'] ?? null) ? $brandingData['branch_address'] : null,
                branchPhone: is_string($brandingData['branch_phone'] ?? null) ? $brandingData['branch_phone'] : null,
                headerBandColor: (string) ($brandingData['header_band_color'] ?? '#283E5D'),
                logoDataUri: is_string($brandingData['logo_data_uri'] ?? null) ? $brandingData['logo_data_uri'] : null,
                signatures: $signatures,
                headerSubtitleEn: is_string($brandingData['header_subtitle_en'] ?? null) ? $brandingData['header_subtitle_en'] : null,
                headerSubtitleUr: is_string($brandingData['header_subtitle_ur'] ?? null) ? $brandingData['header_subtitle_ur'] : null,
                footerNoteEn: is_string($brandingData['footer_note_en'] ?? null) ? $brandingData['footer_note_en'] : null,
                footerNoteUr: is_string($brandingData['footer_note_ur'] ?? null) ? $brandingData['footer_note_ur'] : null,
            ),
            options: $options,
            timezone: (string) ($data['timezone'] ?? 'Asia/Karachi'),
            printedByName: (string) ($data['printed_by_name'] ?? config('darsora.product_name', 'Darsora')),
            verifyBaseUrl: is_string($data['verify_base_url'] ?? null) ? $data['verify_base_url'] : null,
            inlineCss: (string) ($data['inline_css'] ?? ''),
        );
    }
}
