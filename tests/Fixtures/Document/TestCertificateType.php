<?php

declare(strict_types=1);

namespace Tests\Fixtures\Document;

use Modules\Document\Contracts\DocumentType;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;

final class TestCertificateType implements DocumentType
{
    public function key(): string
    {
        return 'test_certificate';
    }

    public function labelKey(): string
    {
        return 'doc_test::types.test_certificate.label';
    }

    public function descriptionKey(): string
    {
        return 'doc_test::types.test_certificate.description';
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
        return true;
    }

    public function numberingSequenceKey(): string
    {
        return 'document.test_certificate';
    }

    public function availableFields(): array
    {
        return [
            'achievement' => 'doc_test::types.test_certificate.fields.achievement',
            'remarks' => 'doc_test::types.test_certificate.fields.remarks',
            'class_name' => 'doc_test::types.test_certificate.fields.class_name',
        ];
    }
}
