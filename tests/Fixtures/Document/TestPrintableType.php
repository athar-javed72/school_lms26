<?php

declare(strict_types=1);

namespace Tests\Fixtures\Document;

use Modules\Document\Contracts\DocumentType;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;

final class TestPrintableType implements DocumentType
{
    public function key(): string
    {
        return 'test_printable_slip';
    }

    public function labelKey(): string
    {
        return 'doc_test::types.test_printable_slip.label';
    }

    public function descriptionKey(): string
    {
        return 'doc_test::types.test_printable_slip.description';
    }

    public function module(): string
    {
        return 'document';
    }

    public function dataProviderClass(): string
    {
        return TestCertificateDataProvider::class;
    }

    public function defaultViewKey(): string
    {
        return 'doc_test::pdf.test-certificate';
    }

    public function paperPreset(): PdfPaperPreset
    {
        return PdfPaperPreset::A4;
    }

    public function orientation(): DocumentOrientation
    {
        return DocumentOrientation::Portrait;
    }

    public function supportedLocaleModes(): array
    {
        return [
            DocumentLocaleMode::En,
            DocumentLocaleMode::Ur,
            DocumentLocaleMode::Bilingual,
        ];
    }

    public function issuable(): bool
    {
        return false;
    }

    public function numberingSequenceKey(): ?string
    {
        return null;
    }

    public function availableFields(): array
    {
        return [];
    }
}
