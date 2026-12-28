<?php

declare(strict_types=1);

namespace Modules\Document\Data;

use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Models\DocumentTemplate;

final readonly class ComposedDocument
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $documentType,
        public ?DocumentTemplate $template,
        public int $templateVersion,
        public string $viewKey,
        public DocumentLocaleMode $localeMode,
        public DocumentOrientation $orientation,
        public string $html,
        public PdfOptions $pdfOptions,
        public TemplateBrandingData $branding,
        public DocumentData $data,
        public array $options,
        public ?string $inlineFooterHtml = null,
    ) {}
}
