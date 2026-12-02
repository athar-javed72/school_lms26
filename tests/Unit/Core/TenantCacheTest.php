<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Support\TenantCache;
use Modules\Core\Tenancy\Tenancy;
use Tests\TestCase;

uses(TestCase::class);

it('refuses TenantCache operations without tenant context', function (): void {
    Tenancy::forget();
    $cache = app(TenantCache::class);

    expect(static fn (): string => $cache->key('lookup:branches:v1'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): mixed => $cache->get('lookup:branches:v1'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): bool => $cache->put('lookup:branches:v1', 'val', 60))->toThrow(MissingTenantContext::class)
        ->and(static fn (): bool => $cache->forever('lookup:branches:v1', 'val'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): bool => $cache->has('lookup:branches:v1'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): bool => $cache->forget('lookup:branches:v1'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): mixed => $cache->remember('lookup:branches:v1', 60, static fn (): string => 'x'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): mixed => $cache->rememberForever('lookup:branches:v1', static fn (): string => 'x'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): int|bool => $cache->increment('counter'))->toThrow(MissingTenantContext::class)
        ->and(static fn (): int|bool => $cache->decrement('counter'))->toThrow(MissingTenantContext::class);
});

it('prefixes cache keys with org:{id}: and isolates values across tenants', function (): void {
    $cache = app(TenantCache::class);

    Tenancy::actAs(11);
    expect($cache->key('lookup:branches:v1'))->toBe('org:11:lookup:branches:v1');
    $cache->put('lookup:branches:v1', 'org-11-branches', 60);

    expect(Cache::get('org:11:lookup:branches:v1'))->toBe('org-11-branches')
        ->and($cache->get('lookup:branches:v1'))->toBe('org-11-branches');

    Tenancy::actAs(22);
    expect($cache->key('lookup:branches:v1'))->toBe('org:22:lookup:branches:v1')
        ->and($cache->get('lookup:branches:v1'))->toBeNull();

    $cache->put('lookup:branches:v1', 'org-22-branches', 60);
    expect($cache->get('lookup:branches:v1'))->toBe('org-22-branches');

    Tenancy::actAs(11);
    expect($cache->get('lookup:branches:v1'))->toBe('org-11-branches');

    Tenancy::forget();
});
