<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Illuminate\Http\Request;

final class AuthRoutes
{
    public static function loginRouteName(Request $request): string
    {
        $platformHost = strtolower((string) config('darsora.hosts.platform'));

        return strtolower($request->getHost()) === $platformHost
            ? 'auth.platform.login'
            : 'auth.login';
    }
}
