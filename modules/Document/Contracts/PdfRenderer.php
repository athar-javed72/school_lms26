<?php

declare(strict_types=1);

namespace Modules\Document\Contracts;

use Modules\Document\Data\PdfOptions;

interface PdfRenderer
{
    public function render(string $html, PdfOptions $options): string;

    /**
     * @param  list<string>  $pdfs
     */
    public function merge(array $pdfs): string;
}
