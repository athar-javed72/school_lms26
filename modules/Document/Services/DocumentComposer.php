<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\View;
use Modules\Core\Contracts\SettingReader;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\Formatting;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Contracts\DocumentType;
use Modules\Document\Data\ComposedDocument;
use Modules\Document\Data\DocumentData;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Data\TemplateBrandingData;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

final class DocumentComposer
{
    private const DEFAULT_HEADER_COLOR = '#283E5D';

    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentTemplateResolver $templateResolver,
        private readonly DocumentPdfStorage $pdfStorage,
        private readonly QrCodeGenerator $qrCodeGenerator,
        private readonly VerificationUrlBuilder $verificationUrlBuilder,
        private readonly SettingReader $settings,
    ) {}

    /**
     * Compose a document for live rendering or issuing.
     *
     * @param  array<string, mixed>  $options
     */
    public function compose(
        string $documentTypeKey,
        DocumentData $data,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
        ?string $serialNo = null,
        ?string $verificationCode = null,
        ?string $printedByName = null,
        ?CarbonImmutable $printedAtUtc = null,
        ?int $institutionId = null,
        ?int $branchId = null,
        array $options = [],
    ): ComposedDocument {
        $type = $this->typeRegistry->get($documentTypeKey);
        $resolvedInstitutionId = $institutionId ?? $data->institutionId;
        $resolvedBranchId = $branchId ?? $data->branchId ?? Tenancy::current()->activeBranchId;

        $resolvedTemplate = $template ?? $this->templateResolver->resolve($type, $resolvedInstitutionId);
        $templateOptions = $resolvedTemplate !== null ? $resolvedTemplate->options : [];
        $normalizedOptions = $this->templateResolver->normalizeOptions(
            array_merge($templateOptions, $options),
            $type,
        );

        $resolvedLocale = $this->resolveLocaleMode($type, $resolvedTemplate, $localeMode);
        $paperPreset = $resolvedTemplate !== null ? $resolvedTemplate->paper_size : $type->paperPreset();
        $orientation = $resolvedTemplate !== null ? $resolvedTemplate->orientation : $type->orientation();
        $viewKey = $this->resolveViewKey($type, $resolvedTemplate);

        $branding = $this->resolveBranding($resolvedInstitutionId, $resolvedBranchId, $normalizedOptions);
        $timezone = $this->resolveTimezone();
        $printedTimestamp = ($printedAtUtc ?? now('UTC')->toImmutable())->setTimezone($timezone);
        $formattedPrintedAt = Formatting::date($printedTimestamp, 'datetime', $timezone, $resolvedLocale->htmlLang());
        $resolvedPrintedBy = $printedByName ?? $this->resolvePrintedByName();

        $qrDataUri = null;
        $verificationUrl = null;
        if ($verificationCode !== null && $verificationCode !== '' && $normalizedOptions['footer']['show_qr']) {
            $verificationUrl = $this->verificationUrlBuilder->build($verificationCode);
            $qrDataUri = $this->qrCodeGenerator->svgDataUri($verificationUrl, 128);
        }

        $html = View::make($viewKey, [
            'documentType' => $type,
            'template' => $resolvedTemplate,
            'templateOptions' => $normalizedOptions,
            'localeMode' => $resolvedLocale,
            'orientation' => $orientation,
            'paperPreset' => $paperPreset,
            'branding' => $branding,
            'data' => $data,
            'serialNo' => $serialNo,
            'verificationCode' => $verificationCode,
            'verificationUrl' => $verificationUrl,
            'qrDataUri' => $qrDataUri,
            'printedBy' => $resolvedPrintedBy,
            'printedAt' => $formattedPrintedAt,
            'fieldsShown' => $normalizedOptions['fields_shown'],
        ])->render();

        $html = $this->injectBrandHeaderStyle($html, $branding->headerBandColor);

        $footerHtml = $this->buildRunningFooterHtml(
            printedBy: $resolvedPrintedBy,
            printedAt: $formattedPrintedAt,
            serialNo: $serialNo,
            verificationCode: $verificationCode,
            localeMode: $resolvedLocale,
            showPrintedBy: $normalizedOptions['footer']['show_printed_by'],
            showPrintedAt: $normalizedOptions['footer']['show_printed_at'],
        );

        $defaultMargin = $paperPreset->defaultMarginMm();
        $pdfOptions = new PdfOptions(
            paperPreset: $paperPreset,
            marginTopMm: $defaultMargin,
            marginBottomMm: max($defaultMargin, 14.0),
            marginLeftMm: $defaultMargin,
            marginRightMm: $defaultMargin,
            printBackground: true,
            headerHtml: null,
            footerHtml: $footerHtml,
            landscape: $orientation === DocumentOrientation::Landscape,
        );

        return new ComposedDocument(
            documentType: $type->key(),
            template: $resolvedTemplate,
            templateVersion: $resolvedTemplate !== null ? $resolvedTemplate->version : 1,
            viewKey: $viewKey,
            localeMode: $resolvedLocale,
            orientation: $orientation,
            html: $html,
            pdfOptions: $pdfOptions,
            branding: $branding,
            data: $data,
            options: $normalizedOptions,
        );
    }

    /**
     * Compose a template preview using the document type's sample() data.
     */
    public function composeSample(
        DocumentType $type,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
    ): ComposedDocument {
        $provider = $this->typeRegistry->resolveProvider($type);
        $sampleData = $provider->sample();

        return $this->compose(
            documentTypeKey: $type->key(),
            data: $sampleData,
            template: $template,
            localeMode: $localeMode,
            serialNo: $type->issuable() ? 'SAMPLE-0001' : null,
            verificationCode: $type->issuable() ? 'SMPL23456789' : null,
            institutionId: $template?->institution_id,
        );
    }

    /**
     * Re-compose an issued document strictly from its frozen content_snapshot (BR-DOC-01).
     */
    public function composeFromIssued(IssuedDocument $issuedDocument, ?string $reprintedByName = null): ComposedDocument
    {
        $snapshot = $issuedDocument->content_snapshot;
        $data = DocumentData::fromSnapshot($snapshot);

        $localeMode = isset($snapshot['locale_mode']) && is_string($snapshot['locale_mode'])
            ? DocumentLocaleMode::tryFrom($snapshot['locale_mode'])
            : null;

        /** @var array<string, mixed> $snapshotOptions */
        $snapshotOptions = is_array($snapshot['template_options'] ?? null) ? $snapshot['template_options'] : [];

        return $this->compose(
            documentTypeKey: $issuedDocument->document_type,
            data: $data,
            template: $issuedDocument->template,
            localeMode: $localeMode,
            serialNo: $issuedDocument->serial_no,
            verificationCode: $issuedDocument->verification_code,
            printedByName: $reprintedByName ?? (is_string($snapshot['issued_by_name'] ?? null) ? $snapshot['issued_by_name'] : null),
            printedAtUtc: $issuedDocument->issued_at,
            institutionId: $data->institutionId,
            branchId: $issuedDocument->branch_id,
            options: $snapshotOptions,
        );
    }

    /**
     * @param  array<string, mixed>  $normalizedOptions
     */
    private function resolveBranding(?int $institutionId, ?int $branchId, array $normalizedOptions): TemplateBrandingData
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $organization = Organization::query()->find($organizationId);
        $institution = $institutionId !== null ? Institution::query()->find($institutionId) : null;
        $branch = $branchId !== null ? Branch::query()->find($branchId) : null;

        $headerOptions = is_array($normalizedOptions['header'] ?? null) ? $normalizedOptions['header'] : [];
        $footerOptions = is_array($normalizedOptions['footer'] ?? null) ? $normalizedOptions['footer'] : [];

        $institutionNameEn = match (true) {
            $institution !== null => $institution->name,
            $organization !== null => $organization->display_name,
            default => (string) config('darsora.product_name', 'Darsora'),
        };

        $institutionNameUr = $institution !== null
            ? $institution->name_ur
            : ($organization !== null ? $organization->display_name_ur : null);

        $branchAddress = ($headerOptions['show_address'] ?? true)
            ? (match (true) {
                $branch !== null && $branch->address !== null => $branch->address,
                $institution !== null && $institution->address !== null => $institution->address,
                $organization !== null => $organization->address,
                default => null,
            })
            : null;

        $branchPhone = ($headerOptions['show_phone'] ?? true)
            ? (match (true) {
                $branch !== null && $branch->phone !== null => $branch->phone,
                $institution !== null && $institution->phone !== null => $institution->phone,
                $organization !== null => $organization->phone,
                default => null,
            })
            : null;

        $logoDataUri = null;
        if (($headerOptions['show_logo'] ?? true) === true) {
            $logoFileId = match (true) {
                $institution !== null && $institution->logo_file_id !== null => $institution->logo_file_id,
                $organization !== null => $organization->logo_file_id,
                default => null,
            };
            if ($logoFileId !== null) {
                $logoFile = StoredFile::query()->find($logoFileId);
                if ($logoFile !== null && $logoFile->isImage()) {
                    $logoDataUri = $this->pdfStorage->imageDataUri($logoFile);
                }
            }
        }

        $headerColor = self::DEFAULT_HEADER_COLOR;
        if (($headerOptions['use_brand_color'] ?? false) === true) {
            $accentScale = $this->settings->get('branding.accent_scale');
            $candidate = is_array($accentScale) && isset($accentScale['steps'][600]) && is_string($accentScale['steps'][600])
                ? $accentScale['steps'][600]
                : $this->settings->get('branding.brand_color');

            if (is_string($candidate) && preg_match('/^#[0-9A-Fa-f]{6}$/', trim($candidate)) === 1) {
                $headerColor = strtoupper(trim($candidate));
            }
        }

        $signatures = [];
        $rawSignatures = is_array($normalizedOptions['signatures'] ?? null) ? $normalizedOptions['signatures'] : [];
        foreach ($rawSignatures as $sig) {
            if (! is_array($sig)) {
                continue;
            }
            $imageDataUri = null;
            $fileUuid = $sig['stored_file_uuid'] ?? null;
            if (is_string($fileUuid) && $fileUuid !== '') {
                $sigFile = StoredFile::query()
                    ->where('uuid', $fileUuid)
                    ->where('mime_type', 'image/png')
                    ->first();

                if ($sigFile !== null) {
                    $imageDataUri = $this->pdfStorage->imageDataUri($sigFile);
                }
            }

            $signatures[] = [
                'label_en' => (string) ($sig['label_en'] ?? ''),
                'label_ur' => is_string($sig['label_ur'] ?? null) ? $sig['label_ur'] : null,
                'image_data_uri' => $imageDataUri,
            ];
        }

        return new TemplateBrandingData(
            institutionNameEn: $institutionNameEn,
            institutionNameUr: $institutionNameUr,
            branchAddress: $branchAddress,
            branchPhone: $branchPhone,
            headerBandColor: $headerColor,
            logoDataUri: $logoDataUri,
            signatures: $signatures,
            headerSubtitleEn: is_string($headerOptions['subtitle_en'] ?? null) ? $headerOptions['subtitle_en'] : null,
            headerSubtitleUr: is_string($headerOptions['subtitle_ur'] ?? null) ? $headerOptions['subtitle_ur'] : null,
            footerNoteEn: is_string($footerOptions['note_en'] ?? null) ? $footerOptions['note_en'] : null,
            footerNoteUr: is_string($footerOptions['note_ur'] ?? null) ? $footerOptions['note_ur'] : null,
        );
    }

    private function resolveLocaleMode(
        DocumentType $type,
        ?DocumentTemplate $template,
        ?DocumentLocaleMode $override,
    ): DocumentLocaleMode {
        $supported = $type->supportedLocaleModes();

        if ($override !== null && in_array($override, $supported, true)) {
            return $override;
        }

        if ($template !== null && in_array($template->locale_mode, $supported, true)) {
            return $template->locale_mode;
        }

        $orgDefault = $this->settings->get('document.default_locale_mode');
        if (is_string($orgDefault)) {
            $parsed = DocumentLocaleMode::tryFrom($orgDefault);
            if ($parsed !== null && in_array($parsed, $supported, true)) {
                return $parsed;
            }
        }

        return $supported[0];
    }

    private function resolveViewKey(DocumentType $type, ?DocumentTemplate $template): string
    {
        if ($template !== null && View::exists($template->view_key)) {
            return $template->view_key;
        }

        return $type->defaultViewKey();
    }

    private function resolveTimezone(): string
    {
        $tz = Tenancy::current()->timezone;
        if (is_string($tz) && $tz !== '') {
            return $tz;
        }

        $orgId = Tenancy::current()->organizationId;
        if ($orgId !== null) {
            $orgTz = Organization::query()->whereKey($orgId)->value('timezone');
            if (is_string($orgTz) && $orgTz !== '') {
                return $orgTz;
            }
        }

        return 'Asia/Karachi';
    }

    private function resolvePrintedByName(): string
    {
        $userId = Tenancy::current()->userId;
        if ($userId === null) {
            return (string) config('darsora.product_name', 'Darsora');
        }

        $name = User::query()->whereKey($userId)->value('name');

        return is_string($name) && $name !== '' ? $name : (string) config('darsora.product_name', 'Darsora');
    }

    private function injectBrandHeaderStyle(string $html, string $hexColor): string
    {
        if ($hexColor === self::DEFAULT_HEADER_COLOR) {
            return $html;
        }

        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $hexColor) !== 1) {
            return $html;
        }

        $style = '<style>.pdf-header-band { background-color: '.$hexColor.'; }</style>';
        $pos = stripos($html, '</head>');
        if ($pos === false) {
            return $style.$html;
        }

        return substr($html, 0, $pos).$style.substr($html, $pos);
    }

    private function buildRunningFooterHtml(
        string $printedBy,
        string $printedAt,
        ?string $serialNo,
        ?string $verificationCode,
        DocumentLocaleMode $localeMode,
        bool $showPrintedBy,
        bool $showPrintedAt,
    ): string {
        $parts = [];
        if ($showPrintedBy) {
            $parts[] = e($printedBy);
        }
        if ($showPrintedAt) {
            $parts[] = '<span dir="ltr">'.e($printedAt).'</span>';
        }
        if ($serialNo !== null && $serialNo !== '') {
            $parts[] = 'Serial: <span dir="ltr">'.e($serialNo).'</span>';
        }
        if ($verificationCode !== null && $verificationCode !== '') {
            $parts[] = 'Code: <span dir="ltr">'.e($verificationCode).'</span>';
        }

        $leftMeta = implode(' | ', $parts);
        $pageLabel = $localeMode === DocumentLocaleMode::Ur
            ? 'صفحہ <span class="pageNumber"></span> از <span class="totalPages"></span>'
            : 'Page <span class="pageNumber"></span> of <span class="totalPages"></span>';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'body{margin:0;padding:0 12mm;font-family:"Noto Sans","Noto Nastaliq Urdu",sans-serif;font-size:7pt;color:#5B626C;width:100%;box-sizing:border-box;}'
            .'.rf{display:flex;justify-content:space-between;align-items:center;border-top:1px solid #DADFE5;padding-top:3px;width:100%;}'
            .'</style></head><body><div class="rf"><span>'.$leftMeta.'</span><span dir="ltr">'.$pageLabel.'</span></div></body></html>';
    }
}
