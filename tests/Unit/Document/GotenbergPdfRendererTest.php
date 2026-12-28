<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Exceptions\RemotePdfAssetForbidden;
use Tests\TestCase;

uses(TestCase::class);

it('binds FakePdfRenderer in tests via FakeAdapters', function (): void {
    expect(app(PdfRenderer::class))->toBeInstanceOf(FakePdfRenderer::class);
});

it('builds the Gotenberg chromium multipart request with inlined html, paper preset, and no remote URLs', function (): void {
    Http::fake([
        'http://gotenberg.test:3000/forms/chromium/convert/html' => Http::response('%PDF-1.4-mock', 200, [
            'Content-Type' => 'application/pdf',
        ]),
    ]);

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        connectTimeout: 3,
        requestTimeout: 15,
        mergeTimeout: 60,
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    View::addNamespace('pdf_fixture', base_path('tests/Fixtures/pdf'));
    $html = view('pdf_fixture::challan')->render();
    $pdf = $renderer->render($html, PdfOptions::a4Landscape());

    expect($pdf)->toBe('%PDF-1.4-mock');

    Http::assertSent(function (Request $request): bool {
        $body = $request->body();
        $contentType = $request->header('Content-Type')[0] ?? '';

        return $request->url() === 'http://gotenberg.test:3000/forms/chromium/convert/html'
            && str_contains($contentType, 'multipart/form-data')
            && str_contains($body, 'name="paperWidth"')
            && str_contains($body, '8.27')
            && str_contains($body, 'name="paperHeight"')
            && str_contains($body, '11.69')
            && str_contains($body, 'name="landscape"')
            && str_contains($body, 'name="marginTop"')
            && str_contains($body, '12mm')
            && str_contains($body, 'name="printBackground"')
            && str_contains($body, 'filename="index.html"')
            && str_contains($body, 'Noto Nastaliq Urdu')
            && str_contains($body, 'عائشہ خان')
            && ! str_contains($body, 'name="url"')
            && ! str_contains($body, 'http://')
            && ! str_contains($body, 'https://');
    });
});

it('inlines local stylesheet references into HTML before sending to Gotenberg', function (): void {
    Http::fake([
        'http://gotenberg.test:3000/forms/chromium/convert/html' => Http::response('%PDF-1.4-inlined', 200),
    ]);

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    $html = '<html><head><link rel="stylesheet" href="pdf.css"></head><body><p>Hello</p></body></html>';
    $pdf = $renderer->render($html, new PdfOptions(PdfPaperPreset::A4));

    expect($pdf)->toBe('%PDF-1.4-inlined');

    Http::assertSent(function (Request $request): bool {
        $body = $request->body();

        return str_contains($body, '<style>')
            && str_contains($body, 'Noto Nastaliq Urdu')
            && ! str_contains($body, '<link rel="stylesheet"');
    });
});

it('rejects any remote URLs in HTML, headers, or CSS', function (string $badHtml): void {
    Http::fake();

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    expect(fn () => $renderer->render($badHtml, PdfOptions::a4()))
        ->toThrow(RemotePdfAssetForbidden::class);

    Http::assertNothingSent();
})->with([
    'remote stylesheet' => ['<html><head><link rel="stylesheet" href="https://cdn.example.com/app.css"></head></html>'],
    'remote image' => ['<html><body><img src="http://evil.example.com/a.png"></body></html>'],
    'protocol-relative script' => ['<html><body><script src="//cdn.example.com/x.js"></script></body></html>'],
    'remote css url' => ['<html><head><style>body { background: url("https://evil.example.com/bg.png"); }</style></head></html>'],
]);

it('fails loudly instead of passing silently when preg_match errors in assertNoRemoteUrls', function (): void {
    Http::fake();

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    $previousLimit = ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '1');

    try {
        $largeHtml = '<html><body><div data=" '.str_repeat('a', 50).' ">ok</div></body></html>';

        expect(fn () => $renderer->prepareHtml($largeHtml))
            ->toThrow(RuntimeException::class, 'preg_match error');
    } finally {
        ini_set('pcre.backtrack_limit', $previousLimit !== false ? $previousLimit : '1000000');
    }

    Http::assertNothingSent();
});

it('returns a single pdf unchanged and rejects empty merge input', function (): void {
    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    expect($renderer->merge(['%PDF-SOLO']))->toBe('%PDF-SOLO')
        ->and(static fn () => $renderer->merge([]))->toThrow(InvalidArgumentException::class);
});

it('renders many documents sequentially via http fake', function (): void {
    Http::fake([
        'http://gotenberg.test:3000/*' => Http::response('%PDF-BATCH', 200),
    ]);

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    $items = [
        ['html' => '<html><body>One</body></html>', 'options' => PdfOptions::a4()],
        ['html' => '<html><body>Two</body></html>', 'options' => PdfOptions::a4()],
    ];

    $sequential = $renderer->renderManyConcurrent($items, 1);
    expect($sequential)->toHaveCount(2)
        ->and($sequential[0]['pdf'])->toBe('%PDF-BATCH')
        ->and($sequential[1]['duration_ms'])->toBeGreaterThanOrEqual(0);
});

it('builds the Gotenberg merge multipart request in deterministic order', function (): void {
    Http::fake([
        'http://gotenberg.test:3000/forms/pdfengines/merge' => Http::response('%PDF-MERGED', 200),
    ]);

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    $merged = $renderer->merge(['%PDF-ONE', '%PDF-TWO']);

    expect($merged)->toBe('%PDF-MERGED');

    Http::assertSent(function (Request $request): bool {
        $body = $request->body();

        $posOne = strpos($body, '000001_part_000001.pdf');
        $posTwo = strpos($body, '000002_part_000002.pdf');

        return $request->url() === 'http://gotenberg.test:3000/forms/pdfengines/merge'
            && $posOne !== false
            && $posTwo !== false
            && $posOne < $posTwo;
    });
});

it('builds the Gotenberg screenshot multipart request at 150 dpi equivalent', function (): void {
    Http::fake([
        'http://gotenberg.test:3000/forms/chromium/screenshot/html' => Http::response("\x89PNG\r\n\x1a\n", 200),
    ]);

    $renderer = new GotenbergPdfRenderer(
        baseUrl: 'http://gotenberg.test:3000',
        presets: config('pdf.presets'),
        http: app(HttpFactory::class),
    );

    $png = $renderer->screenshot('<html><body>Test</body></html>', PdfOptions::a4Landscape(), 150);

    expect(str_starts_with($png, "\x89PNG"))->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $body = $request->body();

        return $request->url() === 'http://gotenberg.test:3000/forms/chromium/screenshot/html'
            && str_contains($body, 'name="format"')
            && str_contains($body, 'png')
            && str_contains($body, 'name="width"')
            && str_contains($body, '1122')
            && str_contains($body, 'name="height"')
            && str_contains($body, '794')
            && str_contains($body, 'name="deviceScaleFactor"')
            && str_contains($body, '1.5625');
    });
});

it('runs document:spike-render with FakePdfRenderer in testing and refuses in production', function (): void {
    $tmpDir = storage_path('app/tmp/spike-unit-'.uniqid('', true));

    try {
        $this->artisan('document:spike-render', [
            '--type' => 'both',
            '--count' => 1,
            '--out' => $tmpDir,
        ])
            ->expectsOutputToContain('Single render p50:')
            ->expectsOutputToContain('Single render p95:')
            ->expectsOutputToContain('Peak memory:')
            ->assertExitCode(0);

        expect(is_file($tmpDir.DIRECTORY_SEPARATOR.'challan.pdf'))->toBeTrue()
            ->and(is_file($tmpDir.DIRECTORY_SEPARATOR.'report-card.pdf'))->toBeTrue();

        $this->app->instance('env', 'production');
        $this->artisan('document:spike-render', ['--type' => 'challan'])
            ->expectsOutputToContain('allowed only in local and staging')
            ->assertExitCode(1);
    } finally {
        $this->app->instance('env', 'testing');
        @unlink($tmpDir.DIRECTORY_SEPARATOR.'challan.pdf');
        @unlink($tmpDir.DIRECTORY_SEPARATOR.'report-card.pdf');
        @rmdir($tmpDir);
    }
});

it('merges challans in chunks of 100 in document:spike-render', function (): void {
    $tmpDir = storage_path('app/tmp/spike-chunk-'.uniqid('', true));

    try {
        $this->artisan('document:spike-render', [
            '--type' => 'challan',
            '--count' => 105,
            '--concurrency' => 4,
            '--out' => $tmpDir,
        ])
            ->expectsOutputToContain('Count: 105 (per type)')
            ->expectsOutputToContain('Merge time:')
            ->assertExitCode(0);

        /** @var FakePdfRenderer $fake */
        $fake = app(PdfRenderer::class);
        expect($fake->renderCount())->toBe(105)
            ->and($fake->mergeCount())->toBe(3)
            ->and(is_file($tmpDir.DIRECTORY_SEPARATOR.'challan-merged.pdf'))->toBeTrue();
    } finally {
        @unlink($tmpDir.DIRECTORY_SEPARATOR.'challan-merged.pdf');
        @rmdir($tmpDir);
    }
});
