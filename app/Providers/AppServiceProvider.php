<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Http\CspNonce;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::useCspNonce($this->app->make(CspNonce::class)->current());

        View::composer('*', function (): void {
            $request = $this->app->bound('request') ? $this->app->make('request') : null;
            $nonce = $this->app->make(CspNonce::class)->current($request);
            Vite::useCspNonce($nonce);
        });
    }
}
