<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Exceptions\ModuleNotEnabled;
use Modules\Core\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

final class EnsureModuleEnabled
{
    public function __construct(
        private readonly EntitlementChecker $entitlements,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        if (! $this->context->hasOrganization()) {
            return $next($request);
        }

        if (! $this->entitlements->isEnabled($this->context->requireOrganization(), $moduleKey)) {
            throw new ModuleNotEnabled($moduleKey);
        }

        return $next($request);
    }
}
