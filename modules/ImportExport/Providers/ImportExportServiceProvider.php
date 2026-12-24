<?php

declare(strict_types=1);

namespace Modules\ImportExport\Providers;

use Modules\Core\Contracts\ImportExport\ExportDefinition;
use Modules\Core\Contracts\ImportExport\ExportJobStarter;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\ImportExport\Console\Commands\PurgeExpiredExportsCommand;
use Modules\ImportExport\Console\Commands\PurgeOldImportRowsCommand;
use Modules\ImportExport\Definitions\Navigation;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\ImportExport\Models\ImportMapping;
use Modules\ImportExport\Services\ColumnMapper;
use Modules\ImportExport\Services\DuplicateDetector;
use Modules\ImportExport\Services\ErrorFileBuilder;
use Modules\ImportExport\Services\ExportJobStarterService;
use Modules\ImportExport\Services\ExportRegistry;
use Modules\ImportExport\Services\ExportWriter;
use Modules\ImportExport\Services\ImportRegistry;
use Modules\ImportExport\Services\ImportValidator;
use Modules\ImportExport\Services\SpreadsheetReader;
use Modules\ImportExport\Services\SpreadsheetSecurityGuard;
use Modules\ImportExport\Services\TemplateBuilder;

final class ImportExportServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'import_export';

    public function register(): void
    {
        $this->app->singleton(ImportRegistry::class);
        $this->app->singleton(ExportRegistry::class);
        $this->app->singleton(SpreadsheetSecurityGuard::class);
        $this->app->singleton(SpreadsheetReader::class);
        $this->app->singleton(TemplateBuilder::class);
        $this->app->singleton(ColumnMapper::class);
        $this->app->singleton(DuplicateDetector::class);
        $this->app->singleton(ImportValidator::class);
        $this->app->singleton(ErrorFileBuilder::class);
        $this->app->singleton(ExportWriter::class);
        $this->app->bind(ExportJobStarter::class, ExportJobStarterService::class);
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function morphMap(): array
    {
        return [
            'import_job' => ImportJob::class,
            'import_job_row' => ImportJobRow::class,
            'import_mapping' => ImportMapping::class,
            'export_job' => ExportJob::class,
        ];
    }

    protected function consoleCommands(): array
    {
        return [
            PurgeExpiredExportsCommand::class,
            PurgeOldImportRowsCommand::class,
        ];
    }

    protected function contributions(): void
    {
        $this->app->make(NavigationRegistry::class)->addMany(Navigation::items());

        $this->registerContributedImportsExports();
    }

    private function registerContributedImportsExports(): void
    {
        /** @var ImportRegistry $imports */
        $imports = $this->app->make(ImportRegistry::class);
        /** @var ExportRegistry $exports */
        $exports = $this->app->make(ExportRegistry::class);

        /** @var array<string, array{folder?: mixed}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $meta) {
            $folder = $meta['folder'] ?? null;
            if (! is_string($folder) || $folder === '') {
                continue;
            }

            $class = "Modules\\{$folder}\\Definitions\\ImportsExports";
            if (! class_exists($class) || ! method_exists($class, 'definitions')) {
                continue;
            }

            /** @var array{imports?: list<class-string>, exports?: list<class-string>} $definitions */
            $definitions = $class::definitions();

            foreach (($definitions['imports'] ?? []) as $importClass) {
                if (! $this->app->bound($importClass)) {
                    $this->app->singleton($importClass);
                }

                /** @var ImportDefinition $instance */
                $instance = $this->app->make($importClass);
                if (! $imports->has($instance->key())) {
                    $imports->register($instance);
                }
            }

            foreach (($definitions['exports'] ?? []) as $exportClass) {
                if (! $this->app->bound($exportClass)) {
                    $this->app->singleton($exportClass);
                }

                /** @var ExportDefinition $instance */
                $instance = $this->app->make($exportClass);
                if (! $exports->has($instance->key())) {
                    $exports->register($instance);
                }
            }
        }
    }
}
