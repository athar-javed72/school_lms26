<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;
use Modules\Identity\Services\PermissionResolver;
use Symfony\Component\HttpFoundation\Response;

final class RequireTwoFactor
{
    public function __construct(
        private readonly PermissionResolver $permissionResolver,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($request->routeIs(
            'auth.two_factor.challenge',
            'auth.two_factor.challenge.verify',
            'auth.platform.two_factor.challenge',
            'auth.platform.two_factor.challenge.verify',
            '*.identity.two_factor.edit',
            '*.identity.two_factor.*',
            '*.identity.password.edit',
            '*.identity.password.update',
        )) {
            return $next($request);
        }

        if (! $this->twoFactorRequired($user)) {
            return $next($request);
        }

        $portal = $this->resolvePortal($user);

        if ($user->must_change_password && ! $request->routeIs('*.identity.password.edit', '*.identity.password.update')) {
            return redirect()->route("{$portal}.identity.password.edit");
        }

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route("{$portal}.identity.two_factor.edit");
        }

        if (! $request->session()->get('auth.two_factor_confirmed')) {
            return redirect()->route($user->isPlatformUser()
                ? 'auth.platform.two_factor.challenge'
                : 'auth.two_factor.challenge');
        }

        return $next($request);
    }

    private function twoFactorRequired(User $user): bool
    {
        if ($user->isPlatformUser()) {
            return true;
        }

        if (! (bool) config('identity.require_two_factor_for_sensitive', true)) {
            return false;
        }

        return $this->permissionResolver->hasSensitivePermission($user);
    }

    private function resolvePortal(User $user): string
    {
        if ($user->isPlatformUser()) {
            return 'platform';
        }

        $portal = $this->context->portal;

        return is_string($portal) && $portal !== '' ? $portal : 'app';
    }
}
