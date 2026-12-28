<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;
use Modules\Core\Data\NumberingFormat;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Modules\Document\Services\DocumentTypeRegistry;
use Tests\Fixtures\Document\TestCertificateType;
use Tests\Fixtures\Document\TestPrintableType;

final class RegistersTestDocumentType
{
    public static function register(): void
    {
        View::addNamespace('doc_test', base_path('tests/Fixtures/Document/views'));
        Lang::addNamespace('doc_test', base_path('tests/Fixtures/Document/lang'));

        /** @var DocumentTypeRegistry $types */
        $types = app(DocumentTypeRegistry::class);
        if (! $types->has('test_certificate')) {
            $types->register(new TestCertificateType);
        }
        if (! $types->has('test_printable_slip')) {
            $types->register(new TestPrintableType);
        }

        /** @var NumberingFormatRegistry $formats */
        $formats = app(NumberingFormatRegistry::class);
        if (! $formats->has('document.test_certificate')) {
            $formats->register('document.test_certificate', new NumberingFormat(
                format: 'TC-{BRANCH}-{YYYY}-{SEQ:4}',
                padding: 4,
                isGapless: false,
                resetPolicy: NumberingResetPolicy::Yearly,
            ));
        }
    }
}
