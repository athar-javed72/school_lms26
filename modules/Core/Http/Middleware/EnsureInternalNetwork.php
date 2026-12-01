<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Support\InternalNetwork;
use Symfony\Component\HttpFoundation\Response;

final class EnsureInternalNetwork
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! InternalNetwork::isInternalRequest($request)) {
            abort(404);
        }

        return $next($request);
    }
}
