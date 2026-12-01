<?php

declare(strict_types=1);

use Modules\Document\Data\PdfOptions;
use Symfony\Component\Process\Process;
use Tests\Support\FakeAdapters;

uses()->group('gotenberg');

function extractPdfText(string $pdfBytes): string
{
    $tmpFile = tempnam(sys_get_temp_dir(), 'darsora_pdf_');
    expect($tmpFile)->not->toBeFalse();

    file_put_contents($tmpFile, $pdfBytes);

    try {
        $process = new Process(['pdftotext', $tmpFile, '-']);
        $process->run();

        expect($process->isSuccessful())->toBeTrue('pdftotext failed: '.$process->getErrorOutput());

        return $process->getOutput();
    } finally {
        @unlink($tmpFile);
    }
}

function extractPdfPageCount(string $pdfBytes): int
{
    $tmpFile = tempnam(sys_get_temp_dir(), 'darsora_pdf_info_');
    expect($tmpFile)->not->toBeFalse();

    file_put_contents($tmpFile, $pdfBytes);

    try {
        $process = new Process(['pdfinfo', $tmpFile]);
        $process->run();

        expect($process->isSuccessful())->toBeTrue('pdfinfo failed: '.$process->getErrorOutput());

        if (preg_match('/^Pages:\s+(\d+)/m', $process->getOutput(), $matches) !== 1) {
            throw new RuntimeException('Unable to parse page count from pdfinfo output: '.$process->getOutput());
        }

        return (int) $matches[1];
    } finally {
        @unlink($tmpFile);
    }
}

it('renders the 3-copy Urdu fee challan on 1 A4 landscape page with exact Urdu text layer', function (): void {
    $renderer = FakeAdapters::useRealPdfRenderer($this->app);

    $html = view('document::pdf.spike.challan')->render();
    $pdf = $renderer->render($html, PdfOptions::a4Landscape());

    expect(str_starts_with($pdf, '%PDF-'))->toBeTrue()
        ->and(extractPdfPageCount($pdf))->toBe(1);

    $text = extractPdfText($pdf);
    $normalized = (string) preg_replace('/\s+/u', ' ', trim($text));

    expect($normalized)->toContain('Ayesha Khan')
        ->and($normalized)->toContain('عائشہ خان')
        ->and($normalized)->toContain('Imran Khan')
        ->and($normalized)->toContain('عمران خان')
        ->and($normalized)->toContain('V-2026-11-000412')
        ->and($normalized)->toContain('Rs 8,500')
        ->and($normalized)->toContain('10 Nov 2026')
        ->and($normalized)->toContain('بینک کاپی')
        ->and($normalized)->toContain('سکول کاپی')
        ->and($normalized)->toContain('والدین کاپی');
});

it('renders the Urdu report card on 1 A4 portrait page with exact Urdu remarks in text layer', function (): void {
    $renderer = FakeAdapters::useRealPdfRenderer($this->app);

    $html = view('document::pdf.spike.report-card')->render();
    $pdf = $renderer->render($html, PdfOptions::a4());

    expect(str_starts_with($pdf, '%PDF-'))->toBeTrue()
        ->and(extractPdfPageCount($pdf))->toBe(1);

    $text = extractPdfText($pdf);
    $normalized = (string) preg_replace('/\s+/u', ' ', trim($text));

    $expectedRemarks = 'عائشہ نے اس سال بہت محنت کی۔ ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔ انگریزی تحریر میں مزید مشق کی ضرورت ہے۔';

    expect($normalized)->toContain('Ayesha Khan')
        ->and($normalized)->toContain('عائشہ خان')
        ->and($normalized)->toContain('Imran Khan')
        ->and($normalized)->toContain('عمران خان')
        ->and($normalized)->toContain($expectedRemarks);
});
