<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class CspReportController
{
    /**
     * Allowlisted CSP directive names for aggregate counting only (never stores raw report bodies or URLs).
     *
     * @var list<string>
     */
    private const ALLOWED_DIRECTIVES = [
        'default-src',
        'script-src',
        'style-src',
        'img-src',
        'connect-src',
        'font-src',
        'frame-ancestors',
        'form-action',
        'base-uri',
        'object-src',
        'report-uri',
        'other',
    ];

    public function __invoke(Request $request, CacheRepository $cache): Response
    {
        $directive = $this->extractAllowlistedDirective($request);
        $bucket = Carbon::now('UTC')->format('Y-m-d-H');
        $expiresAt = Carbon::now('UTC')->addDays(7);

        $totalKey = "csp_reports:total:{$bucket}";
        $directiveKey = "csp_reports:directive:{$directive}:{$bucket}";

        $cache->add($totalKey, 0, $expiresAt);
        $cache->increment($totalKey);

        $cache->add($directiveKey, 0, $expiresAt);
        $cache->increment($directiveKey);

        return response()->noContent();
    }

    private function extractAllowlistedDirective(Request $request): string
    {
        $raw = $request->getContent();
        if ($raw === '') {
            return 'other';
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return 'other';
        }

        $report = $decoded['csp-report'] ?? ($decoded['body'] ?? $decoded);
        if (! is_array($report)) {
            return 'other';
        }

        $candidate = $report['effective-directive']
            ?? $report['effectiveDirective']
            ?? $report['violated-directive']
            ?? null;

        if (! is_string($candidate) || $candidate === '') {
            return 'other';
        }

        $directive = strtolower(trim(explode(' ', $candidate, 2)[0]));

        return in_array($directive, self::ALLOWED_DIRECTIVES, true) ? $directive : 'other';
    }
}
