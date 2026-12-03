<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Modules\Core\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function __construct(
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveLocale($request);

        app()->setLocale($locale);
        Carbon::setLocale($locale === 'ur' ? 'ur' : 'en');
        $this->context->locale = $locale;

        View::share('htmlDir', $locale === 'ur' ? 'rtl' : 'ltr');
        View::share('appLocale', $locale);

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        $user = $request->user();
        if ($user !== null) {
            $userLocale = $user->getAttribute('locale');
            if (is_string($userLocale) && in_array($userLocale, ['en', 'ur'], true)) {
                return $userLocale;
            }
        }

        $queryLocale = $request->query('lang') ?? $request->query('locale');
        if (is_string($queryLocale) && in_array($queryLocale, ['en', 'ur'], true)) {
            $request->session()->put('locale', $queryLocale);

            return $queryLocale;
        }

        $sessionLocale = $request->session()->get('locale');
        if (is_string($sessionLocale) && in_array($sessionLocale, ['en', 'ur'], true)) {
            return $sessionLocale;
        }

        if (is_string($this->context->locale) && in_array($this->context->locale, ['en', 'ur'], true)) {
            return $this->context->locale;
        }

        $fallback = (string) config('app.locale', 'en');

        return in_array($fallback, ['en', 'ur'], true) ? $fallback : 'en';
    }
}
