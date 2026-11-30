<?php

declare(strict_types=1);

use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;
use Modules\Core\Support\ModuleRouteLoader;
use Tests\TestCase;

uses(TestCase::class);

it('registers portalResource routes with kebab URLs, snake_case names, snake_case parameters, and uuid binding', function (): void {
    ModuleRouteLoader::load('fee', 'app', base_path('tests/Fixtures/routes/fee_app.php'));

    $routes = Route::getRoutes();
    $routes->refreshNameLookups();

    $index = $routes->getByName('app.fee.cashier_sessions.index');
    $store = $routes->getByName('app.fee.cashier_sessions.store');
    $show = $routes->getByName('app.fee.cashier_sessions.show');
    $update = $routes->getByName('app.fee.cashier_sessions.update');

    expect($index)->toBeInstanceOf(IlluminateRoute::class)
        ->and($index?->uri())->toBe('app/fee/cashier-sessions')
        ->and($index?->gatherMiddleware())->toContain('portal.app', 'module:fee')
        ->and($store)->toBeInstanceOf(IlluminateRoute::class)
        ->and($store?->uri())->toBe('app/fee/cashier-sessions')
        ->and($show)->toBeInstanceOf(IlluminateRoute::class)
        ->and($show?->uri())->toBe('app/fee/cashier-sessions/{cashier_session}')
        ->and($show?->parameterNames())->toBe(['cashier_session'])
        ->and($show?->bindingFieldFor('cashier_session'))->toBe('uuid')
        ->and($update)->toBeInstanceOf(IlluminateRoute::class)
        ->and($update?->uri())->toBe('app/fee/cashier-sessions/{cashier_session}')
        ->and($update?->bindingFieldFor('cashier_session'))->toBe('uuid');
});
