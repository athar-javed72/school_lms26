<?php

declare(strict_types=1);

namespace Modules\Notification\Support;

use Illuminate\Http\Request;

/**
 * Notification links are followed only when they stay on the current host (no open redirects).
 */
final class SafeRedirect
{
    public static function target(Request $request, string $input = 'redirect'): ?string
    {
        $target = $request->input($input);
        if (! is_string($target) || $target === '') {
            return null;
        }

        if (str_starts_with($target, '/') && ! str_starts_with($target, '//') && ! str_starts_with($target, '/\\')) {
            return $target;
        }

        $host = parse_url($target, PHP_URL_HOST);
        $scheme = parse_url($target, PHP_URL_SCHEME);

        return is_string($host) && strcasecmp($host, $request->getHost()) === 0 && in_array($scheme, ['http', 'https'], true)
            ? $target
            : null;
    }
}
