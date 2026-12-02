<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

final class CorrelationId
{
    public const REQUEST_ATTRIBUTE = 'correlation_id';

    public static function current(): string
    {
        $fromContext = Context::get(self::REQUEST_ATTRIBUTE);
        if (is_string($fromContext) && $fromContext !== '') {
            return $fromContext;
        }

        if (app()->bound('request')) {
            return self::resolve(app('request'));
        }

        return (string) Str::ulid();
    }

    public static function resolve(Request $request): string
    {
        $existing = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        if (InternalNetwork::isInternalRequest($request)) {
            $headerName = (string) config('security.correlation_id.header', 'X-Correlation-Id');
            $incoming = $request->header($headerName);
            if (is_string($incoming) && self::isValid($incoming)) {
                $request->attributes->set(self::REQUEST_ATTRIBUTE, $incoming);

                return $incoming;
            }
        }

        $generated = (string) Str::ulid();
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $generated);

        return $generated;
    }

    public static function isValid(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        $pattern = (string) config('security.correlation_id.pattern', '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/');

        return preg_match($pattern, $value) === 1;
    }
}
