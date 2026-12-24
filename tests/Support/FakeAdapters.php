<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Modules\Core\Adapters\Dns\FakeDnsResolver;
use Modules\Core\Contracts\DnsResolver;
use Modules\Document\Adapters\Pdf\FakePdfRenderer;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Identity\Adapters\FakeBreachedPasswordChecker;
use Modules\Identity\Contracts\BreachedPasswordChecker;
use Modules\Notification\Adapters\FakeSmsGateway;
use Modules\Notification\Contracts\SmsGateway;

final class FakeAdapters
{
    public static function bind(?Application $app = null): void
    {
        $container = $app ?? app();

        $container->singleton(FakePdfRenderer::class, static fn (): FakePdfRenderer => new FakePdfRenderer);
        $container->bind(PdfRenderer::class, FakePdfRenderer::class);

        $container->singleton(FakeBreachedPasswordChecker::class, static fn (): FakeBreachedPasswordChecker => new FakeBreachedPasswordChecker);
        $container->bind(BreachedPasswordChecker::class, FakeBreachedPasswordChecker::class);

        $container->singleton(FakeSmsGateway::class, static fn (): FakeSmsGateway => new FakeSmsGateway);
        $container->bind(SmsGateway::class, FakeSmsGateway::class);

        $container->singleton(FakeDnsResolver::class, static fn (): FakeDnsResolver => new FakeDnsResolver);
        $container->bind(DnsResolver::class, FakeDnsResolver::class);
    }

    public static function useRealPdfRenderer(?Application $app = null): GotenbergPdfRenderer
    {
        $container = $app ?? app();
        $container->bind(PdfRenderer::class, GotenbergPdfRenderer::class);

        $gotenbergUrl = rtrim((string) config('pdf.gotenberg_url', 'http://127.0.0.1:3000'), '/');
        Http::allowStrayRequests([
            $gotenbergUrl.'/*',
        ]);

        return $container->make(GotenbergPdfRenderer::class);
    }
}
