<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Tenancy\TenantResolver;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Tenancy\Tenancy;
use Modules\Core\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ResolveTenant
{
    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = Str::lower(trim($request->getHost()));

        if ($host === '' || $this->isNonTenantHost($host) || $this->hasReservedSlug($host)) {
            throw new NotFoundHttpException;
        }

        $tenant = $this->resolver->resolveByHost($host);

        if ($tenant === null || $tenant->isArchived()) {
            throw new NotFoundHttpException;
        }

        if ($tenant->isRedirect()) {
            $scheme = $request->getScheme();
            $port = $request->getPort();
            $includePort = ($scheme === 'http' && $port !== 80) || ($scheme === 'https' && $port !== 443);
            $portPart = $includePort ? ":{$port}" : '';
            $target = "{$scheme}://{$tenant->redirectToDomain}{$portPart}{$request->getRequestUri()}";

            return redirect()->away($target, 301);
        }

        $this->context->reset();
        $this->context->organizationId = $tenant->organizationId;
        $this->context->organizationUuid = $tenant->organizationUuid;
        $this->context->locale = $tenant->locale;
        $this->context->timezone = $tenant->timezone;
        $this->context->readOnly = $tenant->isSuspended();
        $this->context->correlationId = CorrelationId::resolve($request);

        $request->attributes->set('organization_id', $tenant->organizationId);
        Tenancy::syncLaravelContext($this->context);

        return $next($request);
    }

    private function isNonTenantHost(string $host): bool
    {
        /** @var array<string, mixed> $hosts */
        $hosts = config('darsora.hosts', []);

        foreach (['platform', 'hooks', 'adms', 'api'] as $key) {
            $configured = $hosts[$key] ?? null;
            if (is_string($configured) && $configured !== '' && Str::lower(trim($configured)) === $host) {
                return true;
            }
        }

        $rootDomain = Str::lower(trim((string) config('darsora.root_domain', '')));

        return $rootDomain !== '' && $host === $rootDomain;
    }

    private function hasReservedSlug(string $host): bool
    {
        $rootDomain = Str::lower(trim((string) config('darsora.root_domain', '')));
        if ($rootDomain === '' || ! str_ends_with($host, '.'.$rootDomain)) {
            return false;
        }

        $subdomain = substr($host, 0, -strlen('.'.$rootDomain));
        if ($subdomain === '' || str_contains($subdomain, '.')) {
            return false;
        }

        /** @var list<string> $reserved */
        $reserved = config('darsora.reserved_slugs', []);
        $normalizedReserved = array_map(static fn (string $slug): string => Str::lower(trim($slug)), $reserved);

        return in_array($subdomain, $normalizedReserved, true);
    }
}
