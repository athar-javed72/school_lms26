<?php

declare(strict_types=1);

namespace Modules\Document\Contracts;

use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;

interface DocumentType
{
    public function key(): string;

    public function labelKey(): string;

    public function descriptionKey(): string;

    public function module(): string;

    /**
     * @return class-string<DocumentDataProvider>
     */
    public function dataProviderClass(): string;

    /**
     * Default Blade view key in `{module}::pdf.{document}` format.
     */
    public function defaultViewKey(): string;

    public function paperPreset(): PdfPaperPreset;

    public function orientation(): DocumentOrientation;

    /**
     * @return list<DocumentLocaleMode>
     */
    public function supportedLocaleModes(): array;

    /**
     * True for registered documents with serial numbers and verification codes (e.g. certificates);
     * false for printable-only documents (e.g. fee vouchers, report cards).
     */
    public function issuable(): bool;

    /**
     * Numbering sequence key used when issuing serial numbers (required when issuable() is true).
     */
    public function numberingSequenceKey(): ?string;

    /**
     * Map of optional field keys to translation label keys that template settings may toggle.
     *
     * @return array<string, string>
     */
    public function availableFields(): array;
}
