<?php

declare(strict_types=1);

namespace Modules\Document\Adapters\Pdf;

use Gotenberg\Exceptions\GotenbergApiErrored;
use Gotenberg\Gotenberg;
use Gotenberg\Index;
use Gotenberg\Stream;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use Illuminate\Http\Client\Factory as HttpFactory;
use InvalidArgumentException;
use Modules\Document\Contracts\ConcurrentPdfRenderer;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Exceptions\RemotePdfAssetForbidden;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

final class GotenbergPdfRenderer implements ConcurrentPdfRenderer
{
    private readonly string $baseUrl;

    private ?Client $poolClient = null;

    /**
     * @param  array<string, array{width: float, height: float, landscape: bool, margin_mm?: float}>  $presets
     */
    public function __construct(
        string $baseUrl,
        private readonly int $connectTimeout = 5,
        private readonly int $requestTimeout = 30,
        private readonly int $mergeTimeout = 120,
        private readonly array $presets = [],
        private readonly ?HttpFactory $http = null,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function render(string $html, PdfOptions $options): string
    {
        $request = $this->buildPdfRequest($html, $options);
        $response = Gotenberg::send($request, $this->psrClient($this->requestTimeout));

        return $this->readResponseBody($response);
    }

    /**
     * @param  list<string>  $pdfs
     */
    public function merge(array $pdfs): string
    {
        if ($pdfs === []) {
            throw new InvalidArgumentException('Cannot merge an empty list of PDFs.');
        }

        if (count($pdfs) === 1) {
            return $pdfs[0];
        }

        $streams = [];
        foreach ($pdfs as $index => $pdfBytes) {
            $streams[] = Stream::string(sprintf('part_%06d.pdf', $index + 1), $pdfBytes);
        }

        $sequentialIndex = new class implements Index
        {
            private int $counter = 0;

            public function create(): string
            {
                $this->counter++;

                return sprintf('%06d', $this->counter);
            }
        };

        $request = Gotenberg::pdfEngines($this->baseUrl)
            ->index($sequentialIndex)
            ->merge(...$streams);

        $response = Gotenberg::send($request, $this->psrClient($this->mergeTimeout));

        return $this->readResponseBody($response);
    }

    /**
     * Capture a PNG screenshot at the given DPI equivalent (default 150 DPI) via Gotenberg Chromium screenshot route.
     */
    public function screenshot(string $html, PdfOptions $options, int $dpi = 150): string
    {
        if ($dpi <= 0) {
            throw new InvalidArgumentException('DPI must be a positive integer.');
        }

        $preset = $this->resolvePreset($options->paperPreset);
        $isLandscape = $options->landscape ?? $preset['landscape'];
        $widthInches = $isLandscape ? $preset['height'] : $preset['width'];
        $heightInches = $isLandscape ? $preset['width'] : $preset['height'];

        $widthPx = (int) round($widthInches * 96.0);
        $heightPx = (int) round($heightInches * 96.0);
        $scale = $dpi / 96.0;

        $preparedHtml = $this->prepareHtml($html);

        $request = Gotenberg::chromium($this->baseUrl)
            ->screenshot()
            ->width($widthPx)
            ->height($heightPx)
            ->deviceScaleFactor($scale)
            ->clip()
            ->png()
            ->emulateScreenMediaType()
            ->html(Stream::string('index.html', $preparedHtml));

        $response = Gotenberg::send($request, $this->psrClient($this->requestTimeout));

        return $this->readResponseBody($response);
    }

    /**
     * Render multiple HTML documents concurrently and return PDF bytes plus per-request latency in milliseconds.
     *
     * @param  list<array{html: string, options: PdfOptions}>  $items
     * @return list<array{pdf: string, duration_ms: float}>
     */
    public function renderManyConcurrent(array $items, int $concurrency = 4): array
    {
        if ($items === []) {
            return [];
        }

        $concurrency = max(1, $concurrency);

        if ($concurrency === 1) {
            $results = [];
            foreach ($items as $item) {
                $start = hrtime(true);
                $pdf = $this->render($item['html'], $item['options']);
                $durationMs = (hrtime(true) - $start) / 1_000_000.0;
                $results[] = ['pdf' => $pdf, 'duration_ms' => $durationMs];
            }

            return $results;
        }

        $requests = [];
        foreach ($items as $index => $item) {
            $requests[$index] = $this->buildPdfRequest($item['html'], $item['options']);
        }

        $client = $this->poolClient ??= new Client([
            'connect_timeout' => $this->connectTimeout,
            'timeout' => $this->requestTimeout,
            'http_errors' => false,
        ]);

        $startTimes = [];
        /** @var array<int, array{pdf: string, duration_ms: float}> $results */
        $results = [];
        /** @var array<int, Throwable> $errors */
        $errors = [];

        $generator = static function () use ($requests, &$startTimes): \Generator {
            foreach ($requests as $index => $request) {
                $startTimes[$index] = hrtime(true);
                yield $index => $request;
            }
        };

        $pool = new Pool($client, $generator(), [
            'concurrency' => $concurrency,
            'fulfilled' => function (ResponseInterface $response, int $index) use (&$startTimes, &$results, &$errors): void {
                $durationMs = (hrtime(true) - $startTimes[$index]) / 1_000_000.0;

                if ($response->getStatusCode() < 200 || $response->getStatusCode() > 299) {
                    $errors[$index] = GotenbergApiErrored::createFromResponse($response);

                    return;
                }

                $results[$index] = [
                    'pdf' => $this->readResponseBody($response),
                    'duration_ms' => $durationMs,
                ];
            },
            'rejected' => static function (Throwable $reason, int $index) use (&$errors): void {
                $errors[$index] = $reason;
            },
        ]);

        $pool->promise()->wait();

        if ($errors !== []) {
            ksort($errors);
            $first = reset($errors);
            throw new RuntimeException(
                'Concurrent Gotenberg render failed: '.$first->getMessage(),
                0,
                $first,
            );
        }

        ksort($results);

        return array_values($results);
    }

    public function buildPdfRequest(string $html, PdfOptions $options): RequestInterface
    {
        $preset = $this->resolvePreset($options->paperPreset);
        $preparedHtml = $this->prepareHtml($html);

        $chromium = Gotenberg::chromium($this->baseUrl)
            ->pdf()
            ->paperSize($preset['width'], $preset['height'])
            ->margins(
                $this->formatMm($options->marginTopMm),
                $this->formatMm($options->marginBottomMm),
                $this->formatMm($options->marginLeftMm),
                $this->formatMm($options->marginRightMm),
            )
            ->emulatePrintMediaType();

        if ($options->landscape ?? $preset['landscape']) {
            $chromium->landscape();
        }

        if ($options->printBackground) {
            $chromium->printBackground();
        }

        if ($options->headerHtml !== null) {
            $chromium->header(Stream::string('header.html', $this->prepareHtml($options->headerHtml)));
        }

        if ($options->footerHtml !== null) {
            $chromium->footer(Stream::string('footer.html', $this->prepareHtml($options->footerHtml)));
        }

        return $chromium->html(Stream::string('index.html', $preparedHtml));
    }

    /**
     * Validate that HTML contains no remote asset URLs and inline any local stylesheet or image references.
     */
    public function prepareHtml(string $html): string
    {
        $this->assertNoRemoteUrls($html);

        $modified = false;

        // Inline local <link rel="stylesheet" href="..."> tags when present.
        if (stripos($html, '<link') !== false) {
            $replaced = preg_replace_callback(
                '/<link\b[^>]*rel=["\']stylesheet["\'][^>]*href=["\']([^"\']+)["\'][^>]*\/?>/i',
                function (array $matches) use (&$modified): string {
                    $modified = true;
                    $css = $this->readLocalAsset($matches[1]);

                    return "<style>\n".$css."\n</style>";
                },
                $html,
            );
            if ($replaced === null) {
                throw new RuntimeException('Failed to inline local stylesheets in PDF HTML (preg_replace_callback error: '.preg_last_error_msg().').');
            }
            $html = $replaced;
        }

        // Inline local <img ... src="..."> tags when not already data: URIs.
        if (stripos($html, '<img') !== false) {
            $replaced = preg_replace_callback(
                '/(<img\b[^>]*\bsrc=["\'])([^"\']+)(["\'][^>]*>)/i',
                function (array $matches) use (&$modified): string {
                    $src = trim($matches[2]);
                    if (str_starts_with(strtolower($src), 'data:')) {
                        return $matches[0];
                    }

                    $modified = true;
                    $bytes = $this->readLocalAsset($src);
                    $mime = $this->detectImageMime($src, $bytes);

                    return $matches[1].'data:'.$mime.';base64,'.base64_encode($bytes).$matches[3];
                },
                $html,
            );
            if ($replaced === null) {
                throw new RuntimeException('Failed to inline local images in PDF HTML (preg_replace_callback error: '.preg_last_error_msg().').');
            }
            $html = $replaced;
        }

        if ($modified) {
            $this->assertNoRemoteUrls($html);
        }

        return $html;
    }

    private function assertNoRemoteUrls(string $html): void
    {
        $patterns = [
            '/(?:href|src|action|poster|data)\s*=\s*["\']\s*(?:https?:)?\/\/[^"\'\s>]+/i',
            '/url\(\s*["\']?\s*(?:https?:)?\/\/[^)"\'\s]+/i',
            '/@import\s+(?:url\()?["\']?\s*(?:https?:)?\/\/[^;"\'\)]+/i',
        ];

        foreach ($patterns as $pattern) {
            $result = preg_match($pattern, $html, $matches);
            if ($result === false) {
                throw new RuntimeException(
                    'Failed to scan PDF HTML for remote URLs (preg_match error: '.preg_last_error_msg().').',
                );
            }
            if ($result === 1) {
                throw new RemotePdfAssetForbidden($matches[0]);
            }
        }
    }

    private function readLocalAsset(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '' || str_contains($trimmed, '..') || str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, '//')) {
            throw new RemotePdfAssetForbidden($trimmed);
        }

        $relative = ltrim(str_replace('\\', '/', $trimmed), '/');
        $candidates = [
            resource_path($relative),
            resource_path('css/'.$relative),
            public_path($relative),
            base_path($relative),
        ];

        $allowedRoots = [
            realpath(resource_path()),
            realpath(public_path()),
        ];

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real === false || ! is_file($real)) {
                continue;
            }

            foreach ($allowedRoots as $root) {
                if ($root !== false && str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                    $contents = file_get_contents($real);
                    if ($contents === false) {
                        throw new RuntimeException("Unable to read PDF local asset [{$real}].");
                    }

                    return $contents;
                }
            }
        }

        throw new InvalidArgumentException("Local PDF asset [{$trimmed}] could not be resolved inside resources/ or public/.");
    }

    private function detectImageMime(string $path, string $bytes): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            return 'image/svg+xml';
        }
        if ($ext === 'png') {
            return 'image/png';
        }
        if ($ext === 'jpg' || $ext === 'jpeg') {
            return 'image/jpeg';
        }
        if ($ext === 'webp') {
            return 'image/webp';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->buffer($bytes);

        return is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
    }

    /**
     * @return array{width: float, height: float, landscape: bool}
     */
    private function resolvePreset(PdfPaperPreset $preset): array
    {
        $configured = $this->presets[$preset->value] ?? null;

        if ($configured !== null) {
            return [
                'width' => (float) $configured['width'],
                'height' => (float) $configured['height'],
                'landscape' => (bool) $configured['landscape'],
            ];
        }

        return match ($preset) {
            PdfPaperPreset::A4 => ['width' => 8.27, 'height' => 11.69, 'landscape' => false],
            PdfPaperPreset::A4Landscape => ['width' => 8.27, 'height' => 11.69, 'landscape' => true],
            PdfPaperPreset::Legal => ['width' => 8.5, 'height' => 14.0, 'landscape' => false],
            PdfPaperPreset::A5 => ['width' => 5.83, 'height' => 8.27, 'landscape' => false],
            PdfPaperPreset::Cr80Sheet => ['width' => 8.27, 'height' => 11.69, 'landscape' => false],
        };
    }

    private function formatMm(float $mm): string
    {
        return rtrim(rtrim(number_format($mm, 2, '.', ''), '0'), '.').'mm';
    }

    private function psrClient(int $timeoutSeconds): ClientInterface
    {
        $httpFactory = $this->http ?? new HttpFactory;

        return new class($httpFactory, $this->connectTimeout, $timeoutSeconds) implements ClientInterface
        {
            public function __construct(
                private readonly HttpFactory $http,
                private readonly int $connectTimeout,
                private readonly int $requestTimeout,
            ) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $headers = [];
                foreach ($request->getHeaders() as $name => $values) {
                    $lower = strtolower($name);
                    if ($lower === 'host' || $lower === 'content-type') {
                        continue;
                    }
                    $headers[$name] = implode(', ', $values);
                }

                $bodyStream = $request->getBody();
                if ($bodyStream->isSeekable()) {
                    $bodyStream->rewind();
                }

                $contentType = $request->getHeaderLine('Content-Type');

                return $this->http
                    ->withHeaders($headers)
                    ->connectTimeout($this->connectTimeout)
                    ->timeout($this->requestTimeout)
                    ->withBody($bodyStream->getContents(), $contentType !== '' ? $contentType : 'application/octet-stream')
                    ->send($request->getMethod(), (string) $request->getUri())
                    ->toPsrResponse();
            }
        };
    }

    private function readResponseBody(ResponseInterface $response): string
    {
        $stream = $response->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return $stream->getContents();
    }
}
