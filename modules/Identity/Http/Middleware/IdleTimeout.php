<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\Contracts\SettingReader;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;
use Modules\Identity\Services\PermissionResolver;
use Modules\Identity\Support\AuthRoutes;
use Symfony\Component\HttpFoundation\Response;

final class IdleTimeout
{
    public const SESSION_AUTHENTICATED_AT = 'auth.authenticated_at';

    public const SESSION_LAST_ACTIVITY_AT = 'auth.last_activity_at';

    public function __construct(
        private readonly PermissionResolver $permissionResolver,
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

        $now = CarbonImmutable::now();
        $session = $request->session();

        $authenticatedAt = $session->get(self::SESSION_AUTHENTICATED_AT);
        if (! is_string($authenticatedAt) || $authenticatedAt === '') {
            $session->put(self::SESSION_AUTHENTICATED_AT, $now->toIso8601String());
            $authenticatedAt = $now->toIso8601String();
        }

        $lastActivityAt = $session->get(self::SESSION_LAST_ACTIVITY_AT);
        if (! is_string($lastActivityAt) || $lastActivityAt === '') {
            $lastActivityAt = $authenticatedAt;
        }

        $idleLimitMinutes = $this->idleLimitMinutes($user);
        $absoluteLimitHours = $this->absoluteLimitHours($user);

        $lastActivity = CarbonImmutable::parse($lastActivityAt);
        $authenticated = CarbonImmutable::parse($authenticatedAt);

        $idleExceeded = $lastActivity->addMinutes($idleLimitMinutes)->lessThanOrEqualTo($now);
        $absoluteExceeded = $authenticated->addHours($absoluteLimitHours)->lessThanOrEqualTo($now);

        if ($idleExceeded || $absoluteExceeded) {
            Auth::logout();
            $session->invalidate();
            $session->regenerateToken();

            return redirect()->route(AuthRoutes::loginRouteName($request));
        }

        $session->put(self::SESSION_LAST_ACTIVITY_AT, $now->toIso8601String());

        return $next($request);
    }

    private function idleLimitMinutes(User $user): int
    {
        /** @var array<string, int> $idle */
        $idle = config('security.session.idle_minutes', []);

        if ($user->isPlatformUser()) {
            return (int) ($idle['platform'] ?? 15);
        }

        $ceilingKey = $this->permissionResolver->hasSensitivePermission($user) ? 'sensitive' : 'staff';
        $settingKey = $ceilingKey === 'sensitive'
            ? 'security.idle_minutes_sensitive'
            : 'security.idle_minutes_staff';
        $ceiling = (int) ($idle[$ceilingKey] ?? ($ceilingKey === 'sensitive' ? 15 : 30));

        if (! app(TenantContext::class)->hasOrganization()) {
            return $ceiling;
        }

        $resolved = app(SettingReader::class)->get($settingKey, $ceiling);

        return min($ceiling, (int) $resolved);
    }

    private function absoluteLimitHours(User $user): int
    {
        /** @var array<string, int> $absolute */
        $absolute = config('security.session.absolute_hours', []);

        if ($user->isPlatformUser()) {
            return (int) ($absolute['platform'] ?? 8);
        }

        return (int) ($absolute['staff'] ?? 12);
    }
}
