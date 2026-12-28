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
use Modules\Document\Data\DocumentRenderContext;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Data\TemplateBrandingData;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

final class DocumentComposer
{
    private const DEFAULT_HEADER_COLOR = '#283E5D';

    private static ?string $activeInlineCss = null;

    /** @var array{path: string, mtime: int, css: string}|null */
    private static ?array $cachedPdfStyles = null;

    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentTemplateResolver $templateResolver,
        private readonly DocumentPdfStorage $pdfStorage,
        private readonly QrCodeGenerator $qrCodeGenerator,
        private readonly VerificationUrlBuilder $verificationUrlBuilder,
        private readonly SettingReader $settings,
    ) {}

    /**
     * Return resources/css/pdf.css cached in memory per batch or file modification time.
     */
    public static function inlinePdfStyles(): string
    {
        if (self::$activeInlineCss !== null) {
            return self::$activeInlineCss;
        }

        $path = resource_path('css/pdf.css');
        $mtime = is_file($path) ? (int) filemtime($path) : 0;

        if (
            self::$cachedPdfStyles !== null
            && self::$cachedPdfStyles['path'] === $path
            && self::$cachedPdfStyles['mtime'] === $mtime
        ) {
            return self::$cachedPdfStyles['css'];
        }

        $css = is_file($path) ? (file_get_contents($path) ?: '') : '';
        self::$cachedPdfStyles = [
            'path' => $path,
            'mtime' => $mtime,
            'css' => $css,
        ];

        return $css;
    }

    /**
     * Pre-resolve template, branding, logo, signatures, CSS, timezone, and verify base URL once per batch.
     *
     * @param  array<string, mixed>  $options
     */
    public function prepareContext(
        string $documentTypeKey,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
        ?string $printedByName = null,
        ?int $institutionId = null,
        ?int $branchId = null,
        array $options = [],
    ): DocumentRenderContext {
        $type = $this->typeRegistry->get($documentTypeKey);
        $resolvedBranchId = $branchId ?? Tenancy::current()->activeBranchId;

        $resolvedTemplate = $template ?? $this->templateResolver->resolve($type, $institutionId);
        $templateOptions = $resolvedTemplate !== null ? $resolvedTemplate->options : [];
        $normalizedOptions = $this->templateResolver->normalizeOptions(
            array_merge($templateOptions, $options),
            $type,
        );

        $resolvedLocale = $this->resolveLocaleMode($type, $resolvedTemplate, $localeMode);
        $paperPreset = $resolvedTemplate !== null ? $resolvedTemplate->paper_size : $type->paperPreset();
        $orientation = $resolvedTemplate !== null ? $resolvedTemplate->orientation : $type->orientation();
        $viewKey = $this->resolveViewKey($type, $resolvedTemplate);

        $branding = $this->resolveBranding($institutionId, $resolvedBranchId, $normalizedOptions);
        $timezone = $this->resolveTimezone();
        $resolvedPrintedBy = $printedByName ?? $this->resolvePrintedByName();
        $verifyBaseUrl = $normalizedOptions['footer']['show_qr']
            ? $this->verificationUrlBuilder->baseUrl()
            : null;

        return new DocumentRenderContext(
            documentTypeKey: $type->key(),
            templateId: $resolvedTemplate?->id,
            templateVersion: $resolvedTemplate !== null ? $resolvedTemplate->version : 1,
            viewKey: $viewKey,
            localeMode: $resolvedLocale,
            orientation: $orientation,
            paperPreset: $paperPreset,
            branding: $branding,
            options: $normalizedOptions,
            timezone: $timezone,
            printedByName: $resolvedPrintedBy,
            verifyBaseUrl: $verifyBaseUrl,
            inlineCss: self::inlinePdfStyles(),
        );
    }

    /**
     * Compose a document strictly from a pre-resolved context with zero DB queries or disk reads.
     */
    public function composeWithContext(
        DocumentRenderContext $context,
        DocumentData $data,
        ?string $serialNo = null,
        ?string $verificationCode = null,
        ?string $printedByName = null,
        ?CarbonImmutable $printedAtUtc = null,
        ?DocumentTemplate $template = null,
    ): ComposedDocument {
        $type = $this->typeRegistry->get($context->documentTypeKey);
        $printedTimestamp = ($printedAtUtc ?? now('UTC')->toImmutable())->setTimezone($context->timezone);
        $isUrdu = $context->localeMode === DocumentLocaleMode::Ur;
        $dateLocale = $isUrdu ? 'ur' : 'en';
        $formattedPrintedAt = Formatting::date($printedTimestamp, 'datetime', $context->timezone, $dateLocale);
        $resolvedPrintedBy = $printedByName ?? $context->printedByName;

        $qrDataUri = null;
        $verificationUrl = null;
        $showQr = (bool) ($context->options['footer']['show_qr'] ?? true);
        if ($verificationCode !== null && $verificationCode !== '' && $showQr) {
            $base = $context->verifyBaseUrl ?? $this->verificationUrlBuilder->baseUrl();
            $verificationUrl = $base.'/'.$verificationCode;
            $qrDataUri = $this->qrCodeGenerator->svgDataUri($verificationUrl, 128);
        }

        $previousCss = self::$activeInlineCss;
        self::$activeInlineCss = $context->inlineCss;

        try {
            $html = View::make($context->viewKey, [
                'documentType' => $type,
                'template' => $template,
                'templateOptions' => $context->options,
                'localeMode' => $context->localeMode,
                'orientation' => $context->orientation,
                'paperPreset' => $context->paperPreset,
                'branding' => $context->branding,
                'data' => $data,
                'serialNo' => $serialNo,
                'verificationCode' => $verificationCode,
                'verificationUrl' => $verificationUrl,
                'qrDataUri' => $qrDataUri,
                'printedBy' => $resolvedPrintedBy,
                'printedAt' => $formattedPrintedAt,
                'fieldsShown' => $context->options['fields_shown'] ?? [],
            ])->render();
        } finally {
            self::$activeInlineCss = $previousCss;
        }

        $html = $this->injectBrandHeaderStyle($html, $context->branding->headerBandColor);

        $defaultMargin = $context->paperPreset->defaultMarginMm();
        $showPrintedBy = (bool) ($context->options['footer']['show_printed_by'] ?? true);
        $showPrintedAt = (bool) ($context->options['footer']['show_printed_at'] ?? true);

        $footerHtml = $this->buildRunningFooterHtml(
            printedBy: $resolvedPrintedBy,
            printedAt: $formattedPrintedAt,
            serialNo: $serialNo,
            verificationCode: $verificationCode,
            localeMode: $context->localeMode,
            showPrintedBy: $showPrintedBy,
            showPrintedAt: $showPrintedAt,
            marginMm: $defaultMargin,
        );
        $inlineFooterHtml = $this->buildFooterInnerHtml(
            printedBy: $resolvedPrintedBy,
            printedAt: $formattedPrintedAt,
            serialNo: $serialNo,
            verificationCode: $verificationCode,
            localeMode: $context->localeMode,
            showPrintedBy: $showPrintedBy,
            showPrintedAt: $showPrintedAt,
            staticSinglePage: true,
        );

        $pdfOptions = new PdfOptions(
            paperPreset: $context->paperPreset,
            marginTopMm: $defaultMargin,
            marginBottomMm: max($defaultMargin, 16.0),
            marginLeftMm: $defaultMargin,
            marginRightMm: $defaultMargin,
            printBackground: true,
            headerHtml: null,
            footerHtml: $footerHtml,
            landscape: $context->orientation === DocumentOrientation::Landscape,
        );

        return new ComposedDocument(
            documentType: $context->documentTypeKey,
            template: $template,
            templateVersion: $context->templateVersion,
            viewKey: $context->viewKey,
            localeMode: $context->localeMode,
            orientation: $context->orientation,
            html: $html,
            pdfOptions: $pdfOptions,
            branding: $context->branding,
            data: $data,
            options: $context->options,
            inlineFooterHtml: $inlineFooterHtml,
        );
    }

    /**
     * Combine multiple composed documents into a single HTML payload with one shared head,
     * per-section lang/dir and page breaks, and an inline bottom footer ("Page 1 of 1" / "صفحہ 1 از 1")
     * so Chromium converts the entire chunk in one request without a running footer.
     *
     * @param  list<ComposedDocument>  $documents
     * @return array{html: string, options: PdfOptions}
     */
    public function composeChunk(DocumentRenderContext $context, array $documents): array
    {
        $defaultMargin = $context->paperPreset->defaultMarginMm();
        $isLandscape = $context->orientation === DocumentOrientation::Landscape;
        $minHeightMm = $this->printableHeightMm(
            $context->paperPreset,
            $isLandscape,
            $defaultMargin,
            $defaultMargin,
        );

        $headInner = $this->extractHeadInner($documents[0]->html ?? '', $context->inlineCss);
        $chunkCss = $this->buildChunkLayoutCss($minHeightMm);

        $sections = [];
        foreach ($documents as $index => $doc) {
            [$lang, $dir] = $this->extractHtmlLangDir($doc->html, $doc->localeMode);
            $bodyInner = $this->extractBodyInner($doc->html);
            $footerLang = $doc->localeMode === DocumentLocaleMode::Ur ? 'ur' : 'en';
            $footerDir = $doc->localeMode === DocumentLocaleMode::Ur ? 'rtl' : 'ltr';
            $footerInner = $doc->inlineFooterHtml ?? '';

            $sections[] = '<section class="doc-chunk-section" data-doc-chunk-item="'.$index
                .'" lang="'.e($lang).'" dir="'.e($dir).'">'
                .'<div class="doc-chunk-body">'.$bodyInner.'</div>'
                .'<div class="doc-chunk-footer" lang="'.$footerLang.'" dir="'.$footerDir.'">'.$footerInner.'</div>'
                .'</section>';
        }

        $rootLang = $context->localeMode->htmlLang();
        $rootDir = $context->localeMode->htmlDir();

        $html = '<!DOCTYPE html><html lang="'.$rootLang.'" dir="'.$rootDir.'">'
            .'<head>'.$headInner.'<style>'.$chunkCss.'</style></head>'
            .'<body>'.implode("\n", $sections).'</body></html>';

        $pdfOptions = new PdfOptions(
            paperPreset: $context->paperPreset,
            marginTopMm: $defaultMargin,
            marginBottomMm: $defaultMargin,
            marginLeftMm: $defaultMargin,
            marginRightMm: $defaultMargin,
            printBackground: true,
            headerHtml: null,
            footerHtml: null,
            landscape: $isLandscape,
        );

        return [
            'html' => $html,
            'options' => $pdfOptions,
        ];
    }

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

        $context = $this->prepareContext(
            documentTypeKey: $documentTypeKey,
            template: $resolvedTemplate,
            localeMode: $localeMode,
            printedByName: $printedByName,
            institutionId: $resolvedInstitutionId,
            branchId: $resolvedBranchId,
            options: $options,
        );

        return $this->composeWithContext(
            context: $context,
            data: $data,
            serialNo: $serialNo,
            verificationCode: $verificationCode,
            printedByName: $printedByName,
            printedAtUtc: $printedAtUtc,
            template: $resolvedTemplate,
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
        float $marginMm = 12.0,
    ): string {
        $isUrdu = $localeMode === DocumentLocaleMode::Ur;
        $dir = $isUrdu ? 'rtl' : 'ltr';
        $lang = $isUrdu ? 'ur' : 'en';
        $margin = rtrim(rtrim(number_format($marginMm, 2, '.', ''), '0'), '.').'mm';
        $inner = $this->buildFooterInnerHtml(
            printedBy: $printedBy,
            printedAt: $printedAt,
            serialNo: $serialNo,
            verificationCode: $verificationCode,
            localeMode: $localeMode,
            showPrintedBy: $showPrintedBy,
            showPrintedAt: $showPrintedAt,
            staticSinglePage: false,
        );

        return '<!DOCTYPE html><html lang="'.$lang.'" dir="'.$dir.'"><head><meta charset="utf-8"><style>'
            .'body{margin:0;padding:0 '.$margin.' 2mm '.$margin.';font-family:"Noto Sans","Noto Nastaliq Urdu","Noto Naskh Arabic",sans-serif;font-size:7pt;line-height:1.45;color:#5B626C;width:100%;box-sizing:border-box;}'
            .':lang(ur){font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Noto Sans",sans-serif;font-size:7.5pt;line-height:1.9;}'
            .'.num{font-family:"Noto Sans",sans-serif;font-size:7pt;line-height:1.4;font-variant-numeric:tabular-nums;direction:ltr;unicode-bidi:isolate;white-space:nowrap;}'
            .'.date-ur{font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Noto Sans",sans-serif;font-size:7.5pt;line-height:1.9;font-variant-numeric:tabular-nums;direction:rtl;unicode-bidi:isolate;white-space:nowrap;}'
            .'.rf{display:flex;justify-content:space-between;align-items:center;border-top:1px solid #DADFE5;padding-top:3px;width:100%;gap:8px;}'
            .'</style></head><body>'.$inner.'</body></html>';
    }

    private function buildFooterInnerHtml(
        string $printedBy,
        string $printedAt,
        ?string $serialNo,
        ?string $verificationCode,
        DocumentLocaleMode $localeMode,
        bool $showPrintedBy,
        bool $showPrintedAt,
        bool $staticSinglePage,
    ): string {
        $isUrdu = $localeMode === DocumentLocaleMode::Ur;
        $parts = [];

        if ($showPrintedBy) {
            $parts[] = $isUrdu
                ? 'پرنٹ کنندہ: <bdi>'.e($printedBy).'</bdi>'
                : '<bdi>'.e($printedBy).'</bdi>';
        }
        if ($showPrintedAt) {
            $parts[] = $isUrdu
                ? 'وقتِ اشاعت: <bdi dir="rtl" class="date-ur">'.e($printedAt).'</bdi>'
                : '<bdi dir="ltr" class="num">'.e($printedAt).'</bdi>';
        }
        if ($serialNo !== null && $serialNo !== '') {
            $parts[] = $isUrdu
                ? 'سیریل نمبر: <bdi dir="ltr" class="num">'.e($serialNo).'</bdi>'
                : 'Serial: <bdi dir="ltr" class="num">'.e($serialNo).'</bdi>';
        }
        if ($verificationCode !== null && $verificationCode !== '') {
            $parts[] = $isUrdu
                ? 'تصدیقی کوڈ: <bdi dir="ltr" class="num">'.e($verificationCode).'</bdi>'
                : 'Code: <bdi dir="ltr" class="num">'.e($verificationCode).'</bdi>';
        }

        $meta = implode(' | ', $parts);
        $pageNumberHtml = $staticSinglePage ? '1' : '<span class="pageNumber"></span>';
        $totalPagesHtml = $staticSinglePage ? '1' : '<span class="totalPages"></span>';
        $pageLabel = $isUrdu
            ? '<span lang="ur" dir="rtl">صفحہ <bdi dir="ltr" class="num">'.$pageNumberHtml.'</bdi> از <bdi dir="ltr" class="num">'.$totalPagesHtml.'</bdi></span>'
            : '<bdi dir="ltr" class="num">Page '.$pageNumberHtml.' of '.$totalPagesHtml.'</bdi>';

        $dir = $isUrdu ? 'rtl' : 'ltr';
        $lang = $isUrdu ? 'ur' : 'en';

        return '<div class="rf" dir="'.$dir.'" lang="'.$lang.'"><span>'.$meta.'</span>'.$pageLabel.'</div>';
    }

    private function buildChunkLayoutCss(float $minHeightMm): string
    {
        $minHeight = rtrim(rtrim(number_format($minHeightMm, 2, '.', ''), '0'), '.').'mm';

        return '.doc-chunk-section{display:flex;flex-direction:column;min-height:'.$minHeight.';break-after:page;page-break-after:always;}'
            .'.doc-chunk-section:last-child{break-after:auto;page-break-after:auto;}'
            .'.doc-chunk-body{flex:1 0 auto;}'
            .'.doc-chunk-footer{margin-top:auto;flex-shrink:0;padding-top:2mm;font-family:"Noto Sans","Noto Nastaliq Urdu","Noto Naskh Arabic",sans-serif;font-size:7pt;line-height:1.45;color:#5B626C;width:100%;box-sizing:border-box;}'
            .'.doc-chunk-footer[lang="ur"],.doc-chunk-footer :lang(ur){font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Noto Sans",sans-serif;font-size:7.5pt;line-height:1.9;}'
            .'.doc-chunk-footer .num{font-family:"Noto Sans",sans-serif;font-size:7pt;line-height:1.4;font-variant-numeric:tabular-nums;direction:ltr;unicode-bidi:isolate;white-space:nowrap;}'
            .'.doc-chunk-footer .date-ur{font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Noto Sans",sans-serif;font-size:7.5pt;line-height:1.9;font-variant-numeric:tabular-nums;direction:rtl;unicode-bidi:isolate;white-space:nowrap;}'
            .'.doc-chunk-footer .rf{display:flex;justify-content:space-between;align-items:center;border-top:1px solid #DADFE5;padding-top:3px;width:100%;gap:8px;}';
    }

    private function printableHeightMm(
        PdfPaperPreset $preset,
        bool $isLandscape,
        float $marginTopMm,
        float $marginBottomMm,
    ): float {
        /** @var array<string, array{width?: float|int, height?: float|int}> $presets */
        $presets = config('pdf.presets', []);
        $configured = $presets[$preset->value] ?? null;

        [$widthIn, $heightIn] = match (true) {
            is_array($configured) && isset($configured['width'], $configured['height']) => [
                (float) $configured['width'],
                (float) $configured['height'],
            ],
            $preset === PdfPaperPreset::Legal => [8.5, 14.0],
            $preset === PdfPaperPreset::A5 => [5.83, 8.27],
            default => [8.27, 11.69],
        };

        $pageHeightIn = $isLandscape ? $widthIn : $heightIn;
        $printableMm = ($pageHeightIn * 25.4) - $marginTopMm - $marginBottomMm;

        // Floor to whole mm so sub-pixel Chromium rounding never pushes a 1-page section onto a second page.
        return max(1.0, floor($printableMm));
    }

    private function extractHeadInner(string $html, string $fallbackCss): string
    {
        $headStart = stripos($html, '<head');
        if ($headStart !== false) {
            $headOpenEnd = strpos($html, '>', $headStart);
            $headEnd = strripos($html, '</head>');
            if ($headOpenEnd !== false && $headEnd !== false && $headEnd > $headOpenEnd) {
                return substr($html, $headOpenEnd + 1, $headEnd - $headOpenEnd - 1);
            }
        }

        return '<meta charset="utf-8"><style>'.$fallbackCss.'</style>';
    }

    private function extractBodyInner(string $html): string
    {
        $bodyStart = stripos($html, '<body');
        if ($bodyStart !== false) {
            $bodyOpenEnd = strpos($html, '>', $bodyStart);
            $bodyEnd = strripos($html, '</body>');
            if ($bodyOpenEnd !== false && $bodyEnd !== false && $bodyEnd > $bodyOpenEnd) {
                return substr($html, $bodyOpenEnd + 1, $bodyEnd - $bodyOpenEnd - 1);
            }
        }

        return $html;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractHtmlLangDir(string $html, DocumentLocaleMode $fallbackMode): array
    {
        $lang = $fallbackMode->htmlLang();
        $dir = $fallbackMode->htmlDir();

        $htmlStart = stripos($html, '<html');
        if ($htmlStart === false) {
            return [$lang, $dir];
        }

        $htmlEnd = strpos($html, '>', $htmlStart);
        if ($htmlEnd === false) {
            return [$lang, $dir];
        }

        $openTag = substr($html, $htmlStart, $htmlEnd - $htmlStart + 1);
        if (preg_match('/\blang=["\']([^"\']+)["\']/i', $openTag, $langMatch) === 1) {
            $lang = $langMatch[1];
        }
        if (preg_match('/\bdir=["\']([^"\']+)["\']/i', $openTag, $dirMatch) === 1) {
            $dir = $dirMatch[1];
        }

        return [$lang, $dir];
    }
}
