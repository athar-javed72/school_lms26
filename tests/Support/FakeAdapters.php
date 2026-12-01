<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;

final class FakeAdapters
{
    public static function bind(?Application $app = null): void
    {
        $container = $app ?? app();

        $container->singleton(FakePdfRenderer::class, static fn (): FakePdfRenderer => new FakePdfRenderer);
        $container->bind(PdfRenderer::class, FakePdfRenderer::class);
    }

    public static function useRealPdfRenderer(?Application $app = null): GotenbergPdfRenderer
    {
        $container = $app ?? app();
        $container->bind(PdfRenderer::class, GotenbergPdfRenderer::class);

        return $container->make(GotenbergPdfRenderer::class);
    }
}
