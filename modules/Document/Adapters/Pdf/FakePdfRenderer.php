<?php

declare(strict_types=1);

namespace Modules\Document\Adapters\Pdf;

use Closure;
use InvalidArgumentException;
use Modules\Document\Contracts\ConcurrentPdfRenderer;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Support\PdfPageCounter;

final class FakePdfRenderer implements ConcurrentPdfRenderer
{
    public const DEFAULT_PDF_BYTES = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

    /** @var list<array{html: string, options: PdfOptions}> */
    private array $renders = [];

    /** @var list<list<string>> */
    private array $merges = [];

    /** @var (Closure(string, PdfOptions): ?string)|null */
    private ?Closure $renderHandler = null;

    public function __construct(
        private string $fixedBytes = self::DEFAULT_PDF_BYTES,
    ) {}

    public static function stubPdf(int $pageCount): string
    {
        $pages = max(1, $pageCount);

        return "%PDF-1.4\n"
            ."1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            ."2 0 obj\n<< /Type /Pages /Count {$pages} /Kids [] >>\nendobj\n"
            ."trailer\n<< /Root 1 0 R >>\n"
            ."%%EOF\n";
    }

    public function render(string $html, PdfOptions $options): string
    {
        $this->renders[] = [
            'html' => $html,
            'options' => $options,
        ];

        if ($this->renderHandler !== null) {
            $override = ($this->renderHandler)($html, $options);
            if ($override !== null) {
                return $override;
            }
        }

        if ($this->fixedBytes === self::DEFAULT_PDF_BYTES && str_contains($html, 'data-doc-chunk-item')) {
            $count = substr_count($html, 'data-doc-chunk-item=');
            if ($count > 0) {
                return self::stubPdf($count);
            }
        }

        return $this->fixedBytes;
    }

    /**
     * @param  list<array{html: string, options: PdfOptions}>  $items
     * @return list<array{pdf: string, duration_ms: float}>
     */
    public function renderManyConcurrent(array $items, int $concurrency = 4): array
    {
        $results = [];
        foreach ($items as $item) {
            $results[] = [
                'pdf' => $this->render($item['html'], $item['options']),
                'duration_ms' => 0.0,
            ];
        }

        return $results;
    }

    /**
     * @param  list<string>  $pdfs
     */
    public function merge(array $pdfs): string
    {
        if ($pdfs === []) {
            throw new InvalidArgumentException('Cannot merge an empty list of PDFs.');
        }

        $this->merges[] = $pdfs;

        if ($this->fixedBytes === self::DEFAULT_PDF_BYTES) {
            $hasCountedPdf = false;
            $totalPages = 0;

            foreach ($pdfs as $pdf) {
                $count = PdfPageCounter::count($pdf);
                if ($count !== null) {
                    $hasCountedPdf = true;
                    $totalPages += $count;
                } else {
                    $totalPages += 1;
                }
            }

            if ($hasCountedPdf) {
                return self::stubPdf($totalPages);
            }
        }

        return $this->fixedBytes;
    }

    public function setFixedBytes(string $bytes): void
    {
        $this->fixedBytes = $bytes;
    }

    /**
     * Override render output selectively; return null from the handler to fall back to default bytes.
     *
     * @param  (Closure(string, PdfOptions): ?string)|null  $handler
     */
    public function setRenderHandler(?Closure $handler): void
    {
        $this->renderHandler = $handler;
    }

    /**
     * @return list<array{html: string, options: PdfOptions}>
     */
    public function recordedRenders(): array
    {
        return $this->renders;
    }

    /**
     * @return list<list<string>>
     */
    public function recordedMerges(): array
    {
        return $this->merges;
    }

    public function renderCount(): int
    {
        return count($this->renders);
    }

    public function mergeCount(): int
    {
        return count($this->merges);
    }

    public function reset(): void
    {
        $this->renders = [];
        $this->merges = [];
        $this->renderHandler = null;
    }
}
