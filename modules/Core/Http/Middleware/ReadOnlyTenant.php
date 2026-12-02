<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Exceptions\TenantSuspended;
use Modules\Core\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

final class ReadOnlyTenant
{
    public function __construct(
        private readonly TenantContext $context,
    ) {}

    /**
     * Block mutating HTTP requests when the resolved tenant is suspended.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->context->isReadOnly() && ! $request->isMethodSafe()) {
            throw new TenantSuspended;
        }

        return $next($request);
    }
}
