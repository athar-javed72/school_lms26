<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

final class DeviceTokenCookie
{
    public function name(): string
    {
        return (string) config('identity.device_token_cookie', 'darsora_device');
    }

    public function read(Request $request): ?string
    {
        $value = $request->cookie($this->name());

        return is_string($value) && strlen($value) >= 32 ? $value : null;
    }

    public function ensure(Request $request): string
    {
        $existing = $this->read($request);
        if ($existing !== null) {
            return $existing;
        }

        return Str::random(64);
    }

    public function makeCookie(string $token): SymfonyCookie
    {
        return Cookie::make(
            name: $this->name(),
            value: $token,
            minutes: 60 * 24 * 365 * 2,
            path: '/',
            domain: null,
            secure: true,
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }
}
