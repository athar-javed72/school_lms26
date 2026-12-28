<?php

declare(strict_types=1);

namespace Modules\Document\Adapters\Pdf;

use InvalidArgumentException;
use Modules\Document\Contracts\ConcurrentPdfRenderer;
use Modules\Document\Data\PdfOptions;

final class FakePdfRenderer implements ConcurrentPdfRenderer
{
    public const DEFAULT_PDF_BYTES = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

    /** @var list<array{html: string, options: PdfOptions}> */
    private array $renders = [];

    /** @var list<list<string>> */
    private array $merges = [];

    public function __construct(
        private string $fixedBytes = self::DEFAULT_PDF_BYTES,
    ) {}

    public function render(string $html, PdfOptions $options): string
    {
        $this->renders[] = [
            'html' => $html,
            'options' => $options,
        ];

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

        return $this->fixedBytes;
    }

    public function setFixedBytes(string $bytes): void
    {
        $this->fixedBytes = $bytes;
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
    }
}
