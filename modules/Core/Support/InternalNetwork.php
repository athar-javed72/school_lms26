<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

final class InternalNetwork
{
    public static function isInternalRequest(Request $request): bool
    {
        return self::isInternalIp($request->ip());
    }

    public static function isInternalIp(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        /** @var mixed $cidrs */
        $cidrs = config('security.internal_cidrs', []);
        if (! is_array($cidrs)) {
            return false;
        }

        /** @var list<string> $validCidrs */
        $validCidrs = array_values(array_filter(
            $cidrs,
            static fn (mixed $cidr): bool => is_string($cidr) && $cidr !== '',
        ));

        if ($validCidrs === []) {
            return false;
        }

        return IpUtils::checkIp($ip, $validCidrs);
    }
}
