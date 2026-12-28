<?php

declare(strict_types=1);

namespace Modules\Document\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Blade;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Console\Commands\PurgePrerenderedPdfsCommand;
use Modules\Document\Console\Commands\SmokeRenderCommand;
use Modules\Document\Console\Commands\SpikeRenderCommand;
use Modules\Document\Contracts\DocumentType;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Definitions\Navigation;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Services\DocumentTemplateResolver;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Document\Services\QrCodeGenerator;
use Modules\Document\Services\VerificationCodeGenerator;
use Modules\Document\Services\VerificationUrlBuilder;

final class DocumentServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'document';

    public function register(): void
    {
        $this->app->singleton(DocumentTypeRegistry::class);
        $this->app->singleton(DocumentTemplateResolver::class);
        $this->app->singleton(DocumentPdfStorage::class);
        $this->app->singleton(QrCodeGenerator::class);
        $this->app->singleton(VerificationCodeGenerator::class);
        $this->app->singleton(VerificationUrlBuilder::class);
        $this->app->singleton(DocumentComposer::class);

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
            return "<?php echo '<style>' . \\Modules\\Document\\Services\\DocumentComposer::inlinePdfStyles() . '</style>'; ?>";
        });
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function morphMap(): array
    {
        return [
            'document_template' => DocumentTemplate::class,
            'issued_document' => IssuedDocument::class,
        ];
    }

    protected function consoleCommands(): array
    {
        return [
            SpikeRenderCommand::class,
            SmokeRenderCommand::class,
            PurgePrerenderedPdfsCommand::class,
        ];
    }

    protected function contributions(): void
    {
        $this->app->make(NavigationRegistry::class)->addMany(Navigation::items());

        $this->registerContributedDocumentTypes();
    }

    private function registerContributedDocumentTypes(): void
    {
        /** @var DocumentTypeRegistry $registry */
        $registry = $this->app->make(DocumentTypeRegistry::class);

        /** @var array<string, array{folder?: mixed}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $meta) {
            $folder = $meta['folder'] ?? null;
            if (! is_string($folder) || $folder === '') {
                continue;
            }

            $class = "Modules\\{$folder}\\Definitions\\DocumentTypes";
            if (! class_exists($class) || ! method_exists($class, 'definitions')) {
                continue;
            }

            /** @var list<class-string<DocumentType>> $definitions */
            $definitions = $class::definitions();

            foreach ($definitions as $typeClass) {
                if (! $this->app->bound($typeClass)) {
                    $this->app->singleton($typeClass);
                }

                /** @var DocumentType $instance */
                $instance = $this->app->make($typeClass);
                if (! $registry->has($instance->key())) {
                    $registry->register($instance);
                }
            }
        }
    }
}
