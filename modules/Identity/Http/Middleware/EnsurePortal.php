<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;
use Modules\Identity\Services\PortalAccessResolver;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePortal
{
    public function __construct(
        private readonly PortalAccessResolver $portalAccess,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $this->context->portal = $portal;

        if (! $this->portalAccess->allows($user, $portal)) {
            abort(403);
        }

        return $next($request);
    }
}
