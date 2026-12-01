<?php

declare(strict_types=1);

use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\PdfOptions;

it('returns fixed bytes and records render and merge calls', function (): void {
    $renderer = new FakePdfRenderer;

    expect($renderer)->toBeInstanceOf(PdfRenderer::class);

    $options = PdfOptions::a4Landscape();
    $pdf = $renderer->render('<html><body>Challan</body></html>', $options);

    expect($pdf)->toBe(FakePdfRenderer::DEFAULT_PDF_BYTES)
        ->and($renderer->renderCount())->toBe(1)
        ->and($renderer->recordedRenders())->toHaveCount(1)
        ->and($renderer->recordedRenders()[0]['html'])->toBe('<html><body>Challan</body></html>')
        ->and($renderer->recordedRenders()[0]['options'])->toBe($options);

    $merged = $renderer->merge(['%PDF-1', '%PDF-2']);

    expect($merged)->toBe(FakePdfRenderer::DEFAULT_PDF_BYTES)
        ->and($renderer->mergeCount())->toBe(1)
        ->and($renderer->recordedMerges())->toBe([['%PDF-1', '%PDF-2']]);

    $renderer->setFixedBytes('%PDF-CUSTOM');
    expect($renderer->render('<html></html>', PdfOptions::a4()))->toBe('%PDF-CUSTOM');

    $renderer->reset();
    expect($renderer->renderCount())->toBe(0)
        ->and($renderer->mergeCount())->toBe(0);
});

it('rejects empty pdf list when merging', function (): void {
    $renderer = new FakePdfRenderer;

    expect(fn () => $renderer->merge([]))->toThrow(InvalidArgumentException::class);
});
