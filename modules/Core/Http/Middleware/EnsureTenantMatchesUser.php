<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTenantMatchesUser
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly LoginEventRecorder $loginEventRecorder,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            return $next($request);
        }

        $userOrganizationId = $this->organizationId($user);
        $isPlatformUser = $userOrganizationId === null;
        $mismatch = false;

        if ($isPlatformUser && $this->context->hasOrganization()) {
            $mismatch = true;
        }

        if (! $isPlatformUser && ! $this->context->hasOrganization()) {
            $mismatch = true;
        }

        if (
            ! $isPlatformUser
            && $this->context->hasOrganization()
            && (int) $userOrganizationId !== (int) $this->context->organizationId
        ) {
            $mismatch = true;
        }

        if (! $mismatch) {
            return $next($request);
        }

        $identifier = null;
        foreach (['email', 'mobile_e164', 'username'] as $attribute) {
            $value = data_get($user, $attribute);
            if (is_string($value) && $value !== '') {
                $identifier = $value;
                break;
            }
        }

        $this->loginEventRecorder->record(new LoginEventEntry(
            event: LoginEventType::TenantMismatch,
            organizationId: $this->context->organizationId,
            userId: is_numeric($user->getAuthIdentifier()) ? (int) $user->getAuthIdentifier() : null,
            identifier: $identifier,
            portal: $this->context->portal ?? 'app',
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        ));

        Log::channel('security')->warning('Tenant mismatch logout', [
            'user_id' => $user->getAuthIdentifier(),
            'user_organization_id' => $userOrganizationId,
            'host_organization_id' => $this->context->organizationId,
            'host' => $request->getHost(),
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login')
            ->withErrors(['identifier' => __('identity::auth.tenant_mismatch')]);
    }

    private function organizationId(Authenticatable $user): ?int
    {
        $value = data_get($user, 'organization_id');

        return is_numeric($value) ? (int) $value : null;
    }
}
