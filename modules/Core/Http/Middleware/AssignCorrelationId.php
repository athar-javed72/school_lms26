<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Modules\Core\Support\CorrelationId;
use Symfony\Component\HttpFoundation\Response;

final class AssignCorrelationId
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = CorrelationId::resolve($request);

        Context::add('correlation_id', $correlationId);
        Log::shareContext(['correlation_id' => $correlationId]);

        $response = $next($request);

        $headerName = (string) config('security.correlation_id.header', 'X-Correlation-Id');
        $response->headers->set($headerName, $correlationId);

        return $response;
    }
}
