<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ModuleRouteLoader
{
    public static function load(string $moduleKey, string $file, string $routePath): void
    {
        if (! is_file($routePath)) {
            throw new InvalidArgumentException("Route file [{$routePath}] does not exist for module [{$moduleKey}].");
        }

        if ($file === 'home') {
            self::loadHome($moduleKey, $routePath);

            return;
        }

        $segment = Str::kebab(Str::camel($moduleKey));

        $registrar = match ($file) {
            'app' => Route::middleware(['portal.app', "module:{$moduleKey}"])
                ->prefix("/app/{$segment}")
                ->name("app.{$moduleKey}."),
            'guardian' => Route::middleware(['portal.guardian', "module:{$moduleKey}"])
                ->prefix("/guardian/{$segment}")
                ->name("guardian.{$moduleKey}."),
            'student' => Route::middleware(['portal.student', "module:{$moduleKey}"])
                ->prefix("/student/{$segment}")
                ->name("student.{$moduleKey}."),
            'platform' => Route::domain(self::host('platform'))
                ->middleware(['portal.platform'])
                ->prefix("/platform/{$segment}")
                ->name("platform.{$moduleKey}."),
            'auth' => Route::name('auth.'),
            'public' => Route::middleware(['tenant.public', "module:{$moduleKey}"])
                ->name("public.{$moduleKey}."),
            'webhooks' => Route::domain(self::host('hooks'))
                ->middleware(['webhook', "module:{$moduleKey}"])
                ->prefix('/webhooks')
                ->name("webhooks.{$moduleKey}."),
            'adms' => Route::domain(self::host('adms'))
                ->middleware(['adms', "module:{$moduleKey}"])
                ->prefix('/iclock')
                ->name('adms.'),
            'api' => Route::domain(self::host('api'))
                ->middleware(['api.v1', "module:{$moduleKey}"])
                ->prefix("/api/v1/{$segment}")
                ->name("api.v1.{$moduleKey}."),
            default => throw new InvalidArgumentException("Unsupported module route file [{$file}]."),
        };

        $registrar->group($routePath);
    }

    private static function loadHome(string $moduleKey, string $routePath): void
    {
        foreach (['app', 'guardian', 'student'] as $portal) {
            Route::middleware(["portal.{$portal}", "module:{$moduleKey}"])
                ->prefix('/'.$portal)
                ->group(static function () use ($routePath, $portal): void {
                    $portalName = $portal;
                    require $routePath;
                });
        }

        Route::domain(self::host('platform'))
            ->middleware(['portal.platform', "module:{$moduleKey}"])
            ->prefix('/platform')
            ->group(static function () use ($routePath): void {
                $portalName = 'platform';
                require $routePath;
            });
    }

    private static function host(string $key): string
    {
        $host = config("darsora.hosts.{$key}");

        if (! is_string($host) || $host === '') {
            throw new InvalidArgumentException("Host [darsora.hosts.{$key}] is not configured.");
        }

        return $host;
    }
}
