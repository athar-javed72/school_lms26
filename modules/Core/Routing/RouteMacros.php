<?php

declare(strict_types=1);

namespace Modules\Core\Routing;

use Illuminate\Routing\PendingResourceRegistration;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class RouteMacros
{
    public static function register(): void
    {
        if (Route::hasMacro('portalResource')) {
            return;
        }

        /**
         * Register a portal resource with kebab-case URI segments, snake_case route names
         * and parameter names, and ULID (uuid) route model binding (DEC-128).
         */
        Route::macro('portalResource', function (string $name, string $controller, array $options = []): PendingResourceRegistration {
            $segments = explode('.', $name);

            $kebabSegments = [];
            $snakeSegments = [];
            $parameters = [];
            $bindingFields = [];

            foreach ($segments as $segment) {
                $kebab = Str::kebab(Str::camel(str_replace('-', '_', $segment)));
                $snake = str_replace('-', '_', $kebab);
                $param = Str::singular($snake);

                $kebabSegments[] = $kebab;
                $snakeSegments[] = $snake;
                $parameters[$kebab] = $param;
                $bindingFields[$param] = 'uuid';
            }

            $kebabResource = implode('.', $kebabSegments);
            $snakeResource = implode('.', $snakeSegments);

            /** @var array<string, mixed> $options */
            $mergedOptions = array_merge([
                'names' => $snakeResource,
                'parameters' => $parameters,
            ], $options);

            return Route::resource($kebabResource, $controller, $mergedOptions)
                ->scoped($bindingFields);
        });
    }
}
