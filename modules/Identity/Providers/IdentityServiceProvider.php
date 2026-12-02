<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Modules\Core\Support\ModuleServiceProvider;
use Modules\Identity\Models\User;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'identity';

    protected function routeFiles(): array
    {
        return [];
    }

    protected function morphMap(): array
    {
        return [
            'user' => User::class,
        ];
    }
}
