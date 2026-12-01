<?php

declare(strict_types=1);

namespace Modules\Document\Console\Commands;

use Illuminate\Console\Command;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\PdfOptions;

final class SmokeRenderCommand extends Command
{
    protected $signature = 'document:smoke-render';

    protected $description = 'Render a minimal PDF via Gotenberg to verify the PDF rendering pipeline.';

    public function handle(PdfRenderer $renderer): int
    {
        $start = hrtime(true);
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Smoke</title></head><body><h1>Darsora PDF Smoke</h1></body></html>';

        $pdf = $renderer->render($html, PdfOptions::a4());
        $elapsedMs = round((hrtime(true) - $start) / 1_000_000.0, 2);

        if (! str_starts_with($pdf, '%PDF-') || strlen($pdf) < 100) {
            $this->error('Gotenberg render did not produce a valid PDF payload.');

            return self::FAILURE;
        }

        $bytes = strlen($pdf);
        $this->info("PASS: Gotenberg rendered {$bytes} bytes in {$elapsedMs} ms.");

        return self::SUCCESS;
    }
}
