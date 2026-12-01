<?php

declare(strict_types=1);

namespace Modules\Document\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Blade;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Console\Commands\SmokeRenderCommand;
use Modules\Document\Console\Commands\SpikeRenderCommand;
use Modules\Document\Contracts\PdfRenderer;

final class DocumentServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'document';

    public function register(): void
    {
        $this->app->bind(GotenbergPdfRenderer::class, static function (Application $app): GotenbergPdfRenderer {
            /** @var array{gotenberg_url?: string, connect_timeout?: int, request_timeout?: int, merge_timeout?: int, presets?: array<string, array{width: float, height: float, landscape: bool, margin_mm?: float}>} $config */
            $config = config('pdf', []);

            return new GotenbergPdfRenderer(
                baseUrl: (string) ($config['gotenberg_url'] ?? 'http://gotenberg:3000'),
                connectTimeout: (int) ($config['connect_timeout'] ?? 5),
                requestTimeout: (int) ($config['request_timeout'] ?? 30),
                mergeTimeout: (int) ($config['merge_timeout'] ?? 120),
                presets: $config['presets'] ?? [],
                http: $app->make(HttpFactory::class),
            );
        });

        $this->app->bind(PdfRenderer::class, GotenbergPdfRenderer::class);
    }

    public function boot(): void
    {
        parent::boot();

        Blade::directive('pdfStyles', static function (): string {
            return "<?php echo '<style>' . (file_get_contents(resource_path('css/pdf.css')) ?: '') . '</style>'; ?>";
        });
    }

    protected function routeFiles(): array
    {
        return [];
    }

    protected function consoleCommands(): array
    {
        return [
            SpikeRenderCommand::class,
            SmokeRenderCommand::class,
        ];
    }
}
