<?php

declare(strict_types=1);

use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Support\PdfPageCounter;

it('counts pages via /Root -> /Pages -> /Count including incremental updates', function (): void {
    $pdf = FakePdfRenderer::stubPdf(50);

    expect(PdfPageCounter::count($pdf))->toBe(50);

    $updated = $pdf."\n2 0 obj\n<< /Type /Pages /Count 51 /Kids [] >>\nendobj\n"
        ."trailer\n<< /Root 1 0 R >>\n%%EOF\n";

    expect(PdfPageCounter::count($updated))->toBe(51);
});

it('counts pages from compressed PDF 1.5 /ObjStm object streams', function (): void {
    $obj1 = '<< /Type /Catalog /Pages 2 0 R >>';
    $obj2 = '<< /Type /Pages /Count 37 /Kids [] >>';
    $header = '1 0 2 '.strlen($obj1).' ';
    $payload = gzcompress($header.$obj1.$obj2);
    expect($payload)->not->toBeFalse();

    $pdf = "%PDF-1.5\n"
        ."3 0 obj\n<< /Type /ObjStm /N 2 /First ".strlen($header).' /Filter /FlateDecode /Length '.strlen($payload)." >>\n"
        ."stream\n{$payload}\nendstream\nendobj\n"
        ."trailer\n<< /Root 1 0 R >>\n%%EOF\n";

    expect(PdfPageCounter::count($pdf))->toBe(37);
});

it('returns null for non-PDF payloads or PDFs without a determinable page count', function (): void {
    expect(PdfPageCounter::count('not a pdf'))->toBeNull()
        ->and(PdfPageCounter::count(FakePdfRenderer::DEFAULT_PDF_BYTES))->toBeNull();
});

it('counts pages from real committed Gotenberg PDF assets', function (string $file): void {
    $bytes = file_get_contents(base_path('docs/agent/reports/assets/P02.4/'.$file));
    expect($bytes)->toBeString()
        ->and(PdfPageCounter::count($bytes))->toBe(1);
})->with([
    'en' => ['test-certificate-en.pdf'],
    'ur' => ['test-certificate-ur.pdf'],
    'bilingual' => ['test-certificate-bilingual.pdf'],
]);
