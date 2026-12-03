<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AuthRoutes;
use Symfony\Component\HttpFoundation\Response;

final class EnsureActiveUser
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($this->shouldLogout($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route(AuthRoutes::loginRouteName($request));
        }

        return $next($request);
    }

    private function shouldLogout(User $user): bool
    {
        if ($user->status === UserStatus::Inactive || $user->deactivated_at !== null) {
            return true;
        }

        return $user->locked_until instanceof CarbonImmutable && $user->locked_until->isFuture();
    }
}
