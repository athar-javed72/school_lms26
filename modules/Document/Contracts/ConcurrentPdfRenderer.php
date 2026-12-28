<?php

declare(strict_types=1);

namespace Modules\Document\Contracts;

use Modules\Document\Data\PdfOptions;

/**
 * Optional extension for PDF renderers that can execute multiple render requests concurrently.
 */
interface ConcurrentPdfRenderer extends PdfRenderer
{
    /**
     * Render multiple HTML documents concurrently and return PDF bytes plus per-request latency in ms.
     *
     * @param  list<array{html: string, options: PdfOptions}>  $items
     * @return list<array{pdf: string, duration_ms: float}>
     */
    public function renderManyConcurrent(array $items, int $concurrency = 4): array;
}
