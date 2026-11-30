<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;

it('enforces kebab-case URIs, snake_case route names, and policy authorization on portal/API routes', function (): void {
    /** @var array{uris: list<string>, names: list<string>, name_prefixes: list<string>} $baseline */
    $baseline = require base_path('tests/Fixtures/baseline_routes.php');

    $protectedPrefixes = ['app.', 'guardian.', 'student.', 'platform.', 'api.v1.'];
    $violations = [];

    /** @var IlluminateRoute $route */
    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        $name = $route->getName();

        if (in_array($uri, $baseline['uris'], true)) {
            continue;
        }

        if ($name !== null && in_array($name, $baseline['names'], true)) {
            continue;
        }

        $excludedByPrefix = false;
        if ($name !== null) {
            foreach ($baseline['name_prefixes'] as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $excludedByPrefix = true;
                    break;
                }
            }
        }
        if ($excludedByPrefix) {
            continue;
        }

        if ($name === null || $name === '') {
            $violations[] = "Route [{$uri}] must have a route name.";

            continue;
        }

        // Validate URI segments are kebab-case
        $segments = array_filter(explode('/', trim($uri, '/')), static fn (string $s): bool => $s !== '');
        foreach ($segments as $segment) {
            if (str_starts_with($segment, '{') && str_ends_with($segment, '}')) {
                continue;
            }
            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $segment) !== 1) {
                $violations[] = "Route [{$name}] URI segment [{$segment}] in [{$uri}] must be kebab-case.";
            }
        }

        // Validate route name segments are snake_case
        foreach (explode('.', $name) as $nameSegment) {
            if (preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', $nameSegment) !== 1) {
                $violations[] = "Route [{$name}] segment [{$nameSegment}] must be snake_case.";
            }
        }

        // Check authorization on protected portal and API routes
        $isProtected = false;
        foreach ($protectedPrefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                $isProtected = true;
                break;
            }
        }

        if (! $isProtected) {
            continue;
        }

        $hasMiddlewareAuth = false;
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && (str_starts_with($middleware, 'can:') || str_contains($middleware, 'Authorize'))) {
                $hasMiddlewareAuth = true;
                break;
            }
        }

        if ($hasMiddlewareAuth) {
            continue;
        }

        $actionName = $route->getActionName();
        if ($actionName === 'Closure' || ! str_contains($actionName, '@')) {
            if (class_exists($actionName) && method_exists($actionName, '__invoke')) {
                $controllerClass = $actionName;
                $methodName = '__invoke';
            } else {
                $violations[] = "Protected route [{$name}] must use a controller with authorization.";

                continue;
            }
        } else {
            [$controllerClass, $methodName] = explode('@', $actionName, 2);
        }

        $hasControllerOrRequestAuth = false;
        if (class_exists($controllerClass) && method_exists($controllerClass, $methodName)) {
            $methodRef = new ReflectionMethod($controllerClass, $methodName);

            foreach ($methodRef->getParameters() as $param) {
                $type = $param->getType();
                if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                    $typeName = $type->getName();
                    if (is_subclass_of($typeName, FormRequest::class) && method_exists($typeName, 'authorize')) {
                        $hasControllerOrRequestAuth = true;
                        break;
                    }
                }
            }

            if (! $hasControllerOrRequestAuth && $methodRef->getFileName() !== false) {
                $source = file($methodRef->getFileName());
                if ($source !== false) {
                    $slice = implode('', array_slice($source, $methodRef->getStartLine() - 1, $methodRef->getEndLine() - $methodRef->getStartLine() + 1));
                    if (preg_match('/->authorize\s*\(|Gate::authorize\s*\(/', $slice) === 1) {
                        $hasControllerOrRequestAuth = true;
                    }
                }
            }
        }

        if (! $hasControllerOrRequestAuth) {
            $violations[] = "Protected route [{$name}] has no policy/Gate authorization in middleware, FormRequest, or controller.";
        }
    }

    expect($violations)->toBe([]);
});
