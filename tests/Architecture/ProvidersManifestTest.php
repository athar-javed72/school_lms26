<?php

declare(strict_types=1);

use Modules\Core\Support\ModuleServiceProvider;

it('registers App providers then all 34 module providers in bootstrap/providers.php in manifest order', function (): void {
    /** @var list<class-string> $registered */
    $registered = require base_path('bootstrap/providers.php');

    /** @var array<string, array{provider: class-string}> $manifest */
    $manifest = config('modules');

    $manifestProviders = array_values(array_map(
        static fn (array $meta): string => $meta['provider'],
        $manifest,
    ));

    expect($manifestProviders)->toHaveCount(34);

    $appProviders = [];
    $moduleProviders = [];
    $seenModule = false;

    foreach ($registered as $provider) {
        if (str_starts_with($provider, 'App\\Providers\\')) {
            expect($seenModule)->toBeFalse("App provider [{$provider}] must appear before module providers.");
            $appProviders[] = $provider;
        } else {
            $seenModule = true;
            $moduleProviders[] = $provider;
        }
    }

    expect($appProviders)->not->toBeEmpty()
        ->and($moduleProviders)->toBe($manifestProviders);

    foreach ($moduleProviders as $provider) {
        expect(class_exists($provider))->toBeTrue("Provider [{$provider}] does not exist.")
            ->and(is_subclass_of($provider, ModuleServiceProvider::class))->toBeTrue("Provider [{$provider}] must extend ModuleServiceProvider.");
    }
});
