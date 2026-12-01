<?php

declare(strict_types=1);

use Tests\Support\PdfTextNormalizer;

it('normalizes Unicode to NFC and strips every specified bidi control, BOM, and whitespace class', function (): void {
    // Decomposed NFD Alef + Maddah (U+0627 U+0653) -> NFC Alef With Madda Above (U+0622)
    $decomposed = "\u{0627}\u{0653}ج";
    expect(PdfTextNormalizer::normalize($decomposed))->toBe("\u{0622}ج");

    $controls = [
        'U+200E (LRM)' => "\u{200E}",
        'U+200F (RLM)' => "\u{200F}",
        'U+202A (LRE)' => "\u{202A}",
        'U+202B (RLE)' => "\u{202B}",
        'U+202C (PDF)' => "\u{202C}",
        'U+202D (LRO)' => "\u{202D}",
        'U+202E (RLO)' => "\u{202E}",
        'U+2066 (LRI)' => "\u{2066}",
        'U+2067 (RLI)' => "\u{2067}",
        'U+2068 (FSI)' => "\u{2068}",
        'U+2069 (PDI)' => "\u{2069}",
        'U+FEFF (BOM)' => "\u{FEFF}",
    ];

    foreach ($controls as $label => $char) {
        $input = $char.'عائ'.$char.'شہ'.$char.' خان'.$char;
        expect(PdfTextNormalizer::normalize($input))
            ->toBe(PdfTextNormalizer::normalize('عائشہ خان'), "Failed stripping {$label}");
    }

    // All whitespace variants (space, tab, LF, CR, NBSP)
    $withWhitespace = "عائ \t\n\r\u{00A0}ش ہ\nخ ان";
    expect(PdfTextNormalizer::normalize($withWhitespace))
        ->toBe(PdfTextNormalizer::normalize('عائشہ خان'));

    // Realistic pdftotext Nastaliq extraction sample
    $pdftotextSample = "Ayesha Khan / \u{202B}عائ ش ہ خ ان\u{202C}";
    expect(PdfTextNormalizer::normalize($pdftotextSample))
        ->toContain(PdfTextNormalizer::normalize('عائشہ خان'));
});

it('fails when an Urdu letter is missing or reordered', function (): void {
    $extracted = PdfTextNormalizer::normalize("\u{202B}عائ ش ہ خ ان\u{202C}");

    // Missing letter (ش omitted)
    expect($extracted)->not->toContain(PdfTextNormalizer::normalize('عائہ خان'));

    // Reordered letters (ش and ئ swapped)
    expect($extracted)->not->toContain(PdfTextNormalizer::normalize('عاشئہ خان'));
});
