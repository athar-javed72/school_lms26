<?php

declare(strict_types=1);

use Modules\Document\Services\QrCodeGenerator;
use Modules\Document\Services\VerificationCodeGenerator;
use Tests\TestCase;

uses(TestCase::class);

it('generates an inline SVG QR code data URI without remote references', function (): void {
    $generator = app(QrCodeGenerator::class);

    $dataUri = $generator->svgDataUri('https://school.darsora.test/verify/AB23CD45EF67', 120);

    expect($dataUri)->toStartWith('data:image/svg+xml;base64,');

    $decoded = base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')), true);
    expect($decoded)->toBeString()
        ->and($decoded)->toContain('<svg')
        ->and($decoded)->not->toContain('http://external');
});

it('rejects an empty or overly short verification alphabet configuration', function (): void {
    config()->set('document.verification_code_alphabet', 'ABC');

    expect(static fn () => app(VerificationCodeGenerator::class)->generateUnique())
        ->toThrow(RuntimeException::class);
});
