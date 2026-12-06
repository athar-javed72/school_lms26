<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Exceptions\ExceptionRenderer;
use Modules\Core\Http\Middleware as CoreMw;
use Modules\Identity\Http\Middleware as IdentityMw;
use Modules\Platform\Http\Middleware\RestoreImpersonation;
use Modules\Platform\Http\Middleware\ShareAppChrome;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend([
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
        ]);

        $middleware->alias([
            'auth' => Authenticate::class,
            'module' => CoreMw\EnsureModuleEnabled::class,
            'portal' => IdentityMw\EnsurePortal::class,
            'idempotent' => CoreMw\IdempotencyGuard::class,
            'throttle' => ThrottleRequests::class,
        ]);

        // Tenant host, before login: session and CSRF, no auth.
        $middleware->group('tenant.web', [
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
            CoreMw\ResolveTenant::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
        ]);

        // Login, OTP, password reset pages.
        $middleware->group('tenant.guest', [
            'tenant.web',
            CoreMw\SetLocale::class,
            'throttle:auth',
            SubstituteBindings::class,
        ]);

        // Public admission form and verification pages.
        $middleware->group('tenant.public', [
            'tenant.web',
            CoreMw\SetLocale::class,
            'throttle:public',
            SubstituteBindings::class,
        ]);

        // Platform host, before login.
        $middleware->group('platform.guest', [
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            CoreMw\SetLocale::class,
            'throttle:auth',
            SubstituteBindings::class,
        ]);

        foreach (['app', 'guardian', 'student'] as $portal) {
            $middleware->group("portal.{$portal}", [
                'tenant.web',
                'auth',
                CoreMw\EnsureTenantMatchesUser::class,
                IdentityMw\EnsureActiveUser::class,
                IdentityMw\RequireTwoFactor::class,
                IdentityMw\IdleTimeout::class,
                "portal:{$portal}",
                CoreMw\SetBranchContext::class,
                RestoreImpersonation::class,
                ShareAppChrome::class,
                CoreMw\ReadOnlyTenant::class,
                CoreMw\SetLocale::class,
                SubstituteBindings::class,
            ]);
        }

        // Platform host: no tenant, platform users only, 2FA always.
        $middleware->group('portal.platform', [
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            'auth',
            IdentityMw\EnsurePlatformUser::class,
            IdentityMw\RequireTwoFactor::class,
            IdentityMw\IdleTimeout::class,
            'portal:platform',
            CoreMw\SetLocale::class,
            SubstituteBindings::class,
        ]);

        // Gateway and provider callbacks: no session, no CSRF.
        $middleware->group('webhook', [
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
            'throttle:webhooks',
        ]);

        // ZKTeco ADMS firmware paths (DEC-29).
        $middleware->group('adms', [
            CoreMw\AssignCorrelationId::class,
            'throttle:adms',
        ]);

        // API v1 (R2).
        $middleware->group('api.v1', [
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
            'throttle:api',
            SubstituteBindings::class,
        ]);

        $middleware->priority([
            CoreMw\AssignCorrelationId::class,
            CoreMw\SecurityHeaders::class,
            CoreMw\ResolveTenant::class,
            StartSession::class,
            Authenticate::class,
            CoreMw\EnsureTenantMatchesUser::class,
            CoreMw\SetBranchContext::class,
            CoreMw\EnsureModuleEnabled::class,
            SubstituteBindings::class,
            ValidateSignature::class,
        ]);

        $middleware->redirectGuestsTo(static function ($request): string {
            $platformHost = strtolower((string) config('darsora.hosts.platform'));
            if (strtolower($request->getHost()) === $platformHost) {
                return route('auth.platform.login');
            }

            return route('auth.login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ExceptionRenderer::register($exceptions);
    })
    ->create();
