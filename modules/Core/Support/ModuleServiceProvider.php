<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

abstract class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Module key from config/modules.php, e.g. 'fee'.
     */
    protected string $moduleKey;

    /**
     * Route files to load from routes/ (without .php extension).
     *
     * @return list<string>
     */
    abstract protected function routeFiles(): array;

    /**
     * Explicit event-to-listener map (auto-discovery is disabled).
     *
     * @return array<class-string, list<class-string>>
     */
    protected function listeners(): array
    {
        return [];
    }

    /**
     * Morph map aliases owned by this module (DEC-98).
     *
     * @return array<string, class-string<Model>>
     */
    protected function morphMap(): array
    {
        return [];
    }

    /**
     * Console commands registered by this module.
     *
     * @return list<class-string>
     */
    protected function consoleCommands(): array
    {
        return [];
    }

    /**
     * Register Definitions/* and Contributions/* into registries.
     */
    protected function contributions(): void {}

    public function boot(): void
    {
        $path = $this->modulePath();

        if (is_dir($path.'/Database/Migrations')) {
            $this->loadMigrationsFrom($path.'/Database/Migrations');
        }

        if (is_dir($path.'/resources/views')) {
            $this->loadViewsFrom($path.'/resources/views', $this->moduleKey);
        }

        if (is_dir($path.'/lang')) {
            $this->loadTranslationsFrom($path.'/lang', $this->moduleKey);
        }

        if (is_dir($path.'/resources/views/components')) {
            Blade::anonymousComponentPath($path.'/resources/views/components');
        }

        foreach ($this->listeners() as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }

        $morphMap = $this->morphMap();
        if ($morphMap !== []) {
            Relation::morphMap($morphMap);
        }

        if ($this->app->runningInConsole()) {
            $commands = $this->consoleCommands();
            if ($commands !== []) {
                $this->commands($commands);
            }
        }

        $this->contributions();

        if (! $this->app->routesAreCached()) {
            foreach ($this->routeFiles() as $file) {
                ModuleRouteLoader::load($this->moduleKey, $file, $path.'/routes/'.$file.'.php');
            }
        }
    }

    protected function modulePath(): string
    {
        $folder = config("modules.{$this->moduleKey}.folder");

        if (! is_string($folder) || $folder === '') {
            throw new \InvalidArgumentException("Module [{$this->moduleKey}] is not registered in config/modules.php.");
        }

        return base_path('modules/'.$folder);
    }

    protected function urlSegment(): string
    {
        return Str::kebab(Str::camel($this->moduleKey));
    }
}
