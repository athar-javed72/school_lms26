<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Modules\Core\Http\CspNonce;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public const EXTRA_DIRECTIVES_ATTRIBUTE = 'csp_extra_directives';

    public function __construct(
        private readonly CspNonce $cspNonce,
    ) {}

    /**
     * Append per-request CSP directive sources (for example payment hosts on payment pages).
     *
     * @param  string|list<string>  $sources
     */
    public static function appendDirective(Request $request, string $directive, string|array $sources): void
    {
        /** @var array<string, list<string>> $existing */
        $existing = $request->attributes->get(self::EXTRA_DIRECTIVES_ATTRIBUTE, []);
        $normalizedSources = is_array($sources) ? $sources : [$sources];

        $merged = array_values(array_unique(array_merge(
            $existing[$directive] ?? [],
            array_filter($normalizedSources, static fn (string $s): bool => $s !== ''),
        )));

        $existing[$directive] = $merged;
        $request->attributes->set(self::EXTRA_DIRECTIVES_ATTRIBUTE, $existing);
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = $this->cspNonce->current($request);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        $response->headers->set('Content-Security-Policy', $this->buildCspHeader($request, $nonce));
        $response->headers->set('X-Content-Type-Options', (string) config('security.headers.x_content_type_options', 'nosniff'));
        $response->headers->set('X-Frame-Options', (string) config('security.headers.x_frame_options', 'DENY'));
        $response->headers->set('Referrer-Policy', (string) config('security.headers.referrer_policy', 'strict-origin-when-cross-origin'));
        $response->headers->set('Permissions-Policy', (string) config('security.headers.permissions_policy', 'camera=(self), geolocation=(self), microphone=()'));

        if (! $this->isAdmsHost($request)) {
            $response->headers->set('Strict-Transport-Security', $this->buildHstsHeader($request));
        }

        return $response;
    }

    private function buildCspHeader(Request $request, string $nonce): string
    {
        $rawDirectives = config('security.csp.directives', []);
        /** @var array<string, list<string>> $directives */
        $directives = is_array($rawDirectives) ? $rawDirectives : [];

        $rawExtraDirectives = $request->attributes->get(self::EXTRA_DIRECTIVES_ATTRIBUTE, []);
        if (is_array($rawExtraDirectives)) {
            foreach ($rawExtraDirectives as $directive => $sources) {
                if (! is_string($directive) || ! is_array($sources)) {
                    continue;
                }

                $existing = $directives[$directive] ?? [];
                $extraStrings = array_values(array_filter($sources, static fn (mixed $item): bool => is_string($item) && $item !== ''));
                $directives[$directive] = array_merge($existing, $extraStrings);
            }
        }

        $segments = [];
        foreach ($directives as $directive => $sources) {
            if ($sources === []) {
                continue;
            }

            $resolvedSources = [];
            foreach ($sources as $source) {
                if ($source === '') {
                    continue;
                }
                $resolvedSources[] = str_replace('{nonce}', $nonce, $source);
            }

            $resolvedSources = array_values(array_unique($resolvedSources));
            if ($resolvedSources !== []) {
                $segments[] = $directive.' '.implode(' ', $resolvedSources);
            }
        }

        $reportUri = $this->resolveReportUri();
        if ($reportUri !== '') {
            $segments[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $segments);
    }

    private function resolveReportUri(): string
    {
        $reportRoute = (string) config('security.csp.report_route', 'core.csp_reports.store');
        if ($reportRoute !== '' && Route::has($reportRoute)) {
            return route($reportRoute, [], false);
        }

        return (string) config('security.csp.report_path', '/csp-reports');
    }

    private function buildHstsHeader(Request $request): string
    {
        $maxAge = (int) config('security.hsts.max_age', 31536000);
        $parts = ["max-age={$maxAge}"];

        if ((bool) config('security.hsts.include_subdomains', true)) {
            $parts[] = 'includeSubDomains';
        }

        $preloadConfigured = (bool) config('security.hsts.preload', true);
        $rootDomain = (string) config('darsora.root_domain', '');

        if ($preloadConfigured
            && app()->environment('production')
            && $rootDomain !== ''
            && $request->getHost() === $rootDomain) {
            $parts[] = 'preload';
        }

        return implode('; ', $parts);
    }

    private function isAdmsHost(Request $request): bool
    {
        $admsHost = (string) config('darsora.hosts.adms', '');

        return $admsHost !== '' && $request->getHost() === $admsHost;
    }
}
