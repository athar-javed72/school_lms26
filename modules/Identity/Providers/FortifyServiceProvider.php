<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Modules\Identity\Models\User;
use Modules\Identity\Services\Fortify\AuthenticateUser;
use Modules\Identity\Services\Fortify\FortifyLoginResponse;
use Modules\Identity\Services\HomeRedirector;

final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, FortifyLoginResponse::class);

        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Fortify::authenticateUsing(
            static fn (Request $request): ?User => app(AuthenticateUser::class)($request),
        );

        Fortify::redirects('login', static fn (): string => app(HomeRedirector::class)->url());
    }
}
