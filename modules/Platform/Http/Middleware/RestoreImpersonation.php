<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\Tenancy\TenantContext;
use Modules\Platform\Models\SupportAccessGrant;
use Symfony\Component\HttpFoundation\Response;

final class RestoreImpersonation
{
    public function __construct(
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        $grantId = $request->session()->get('support_grant_id');

        if (! is_numeric($impersonatorId) || ! is_numeric($grantId)) {
            return $next($request);
        }

        $grant = SupportAccessGrant::query()->find((int) $grantId);
        if (! $grant instanceof SupportAccessGrant || ! $grant->isActive()) {
            $request->session()->forget(['impersonator_id', 'support_grant_id']);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('auth.login');
        }

        $this->context->impersonatorId = (int) $impersonatorId;

        return $next($request);
    }
}
