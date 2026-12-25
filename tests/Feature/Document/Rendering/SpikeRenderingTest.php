<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Modules\Document\Data\PdfOptions;
use Symfony\Component\Process\Process;
use Tests\Support\FakeAdapters;
use Tests\Support\PdfTextNormalizer;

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

it('renders the 3-copy Urdu fee challan on 1 A4 landscape page with normalized Urdu text layer', function (): void {
    $renderer = FakeAdapters::useRealPdfRenderer($this->app);
    View::addNamespace('pdf_fixture', base_path('tests/Fixtures/pdf'));

    $html = view('pdf_fixture::challan')->render();
    $pdf = $renderer->render($html, PdfOptions::a4Landscape());

    expect(str_starts_with($pdf, '%PDF-'))->toBeTrue()
        ->and(extractPdfPageCount($pdf))->toBe(1);

    $rawText = extractPdfText($pdf);
    $rawCompact = (string) preg_replace('/\s+/u', ' ', trim($rawText));
    $normalized = PdfTextNormalizer::normalize($rawText);

    expect($rawCompact)->toContain('Ayesha Khan')
        ->and($rawCompact)->toContain('Imran Khan')
        ->and($rawCompact)->toContain('V-2026-11-000412')
        ->and($rawCompact)->toContain('Rs 8,500')
        ->and($rawCompact)->toContain('10 Nov 2026')
        ->and($rawCompact)->toContain('Bank Stamp / Sign')
        ->and($rawCompact)->toContain('School Stamp / Sign')
        ->and($rawCompact)->toContain('Parent Signature')
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('Ayesha Khan'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('عائشہ خان'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('Imran Khan'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('عمران خان'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('V-2026-11-000412'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('Rs 8,500'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('10 Nov 2026'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('بینک کاپی'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('سکول کاپی'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('والدین کاپی'));
});

it('renders the Urdu report card on 1 A4 portrait page with normalized Urdu remarks in text layer', function (): void {
    $renderer = FakeAdapters::useRealPdfRenderer($this->app);
    View::addNamespace('pdf_fixture', base_path('tests/Fixtures/pdf'));

    $html = view('pdf_fixture::report-card')->render();
    $pdf = $renderer->render($html, PdfOptions::a4());

    expect(str_starts_with($pdf, '%PDF-'))->toBeTrue()
        ->and(extractPdfPageCount($pdf))->toBe(1);

    $rawText = extractPdfText($pdf);
    $rawCompact = (string) preg_replace('/\s+/u', ' ', trim($rawText));
    $normalized = PdfTextNormalizer::normalize($rawText);

    $sentence1 = 'عائشہ نے اس سال بہت محنت کی۔';
    $sentence2 = 'ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔';
    $sentence3 = 'انگریزی تحریر میں مزید مشق کی ضرورت ہے۔';

    expect($rawCompact)->toContain('Ayesha Khan')
        ->and($rawCompact)->toContain('Imran Khan')
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('Ayesha Khan'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('عائشہ خان'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('Imran Khan'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize('عمران خان'))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize($sentence1))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize($sentence2))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize($sentence3))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize("{$sentence1} {$sentence2} {$sentence3}"));
});
