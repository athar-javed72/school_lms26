<?php

declare(strict_types=1);

namespace Modules\Platform\Providers;

use Modules\Core\Contracts\Tenancy\TenantResolver;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Platform\Services\DomainTenantResolver;

final class PlatformServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'platform';

    public function register(): void
    {
        $this->app->singleton(TenantResolver::class, DomainTenantResolver::class);
    }

    protected function routeFiles(): array
    {
        return [];
    }
}
