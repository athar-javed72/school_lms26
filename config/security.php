<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Internal Network CIDRs (DEC-231)
    |--------------------------------------------------------------------------
    |
    | Requests originating from outside these CIDRs receive 404 on /internal/*
    | routes and cannot supply incoming X-Correlation-Id headers.
    |
    */
    'internal_cidrs' => array_values(array_filter(array_map(
        static fn (string $cidr): string => trim($cidr),
        explode(',', (string) env('SECURITY_INTERNAL_CIDRS', '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16')),
    ))),

    'correlation_id' => [
        'header' => 'X-Correlation-Id',
        'pattern' => '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (DEC-30, D12 Part 1 12.7)
    |--------------------------------------------------------------------------
    |
    | Base CSP directives applied to responses. Per-route additions (such as
    | payment provider form-action hosts on payment pages) may be appended to
    | the request via SecurityHeaders::appendDirective() without mutating
    | global configuration.
    |
    */
    'csp' => [
        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{nonce}'"],
            'style-src' => ["'self'", "'nonce-{nonce}'"],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'connect-src' => ["'self'"],
            'font-src' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'base-uri' => ["'none'"],
            'object-src' => ["'none'"],
        ],
        'report_route' => 'core.csp_reports.store',
        'report_path' => '/csp-reports',
    ],

    'headers' => [
        'x_content_type_options' => 'nosniff',
        'x_frame_options' => 'DENY',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'camera=(self), geolocation=(self), microphone=()',
    ],

    'hsts' => [
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', true),
        'preload' => (bool) env('SECURITY_HSTS_PRELOAD', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound URL guard (DEC-327, Master §12)
    |--------------------------------------------------------------------------
    |
    | Restricts tenant- and admin-configured outbound URLs to HTTPS on
    | allowlisted ports resolving only to public IPs. allow_insecure may only
    | take effect in local or testing environments (for local capture servers).
    |
    */
    'outbound' => [
        'allow_insecure' => (bool) env('SECURITY_OUTBOUND_ALLOW_INSECURE', false),
        'allowed_ports' => array_values(array_filter(array_map(
            static fn (string $port): int => (int) trim($port),
            explode(',', (string) env('SECURITY_OUTBOUND_ALLOWED_PORTS', '443')),
        ), static fn (int $port): bool => $port > 0 && $port <= 65535)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Session idle and absolute lifetimes (DEC-189)
    |--------------------------------------------------------------------------
    |
    | Idle timeout defaults per audience. Organization settings may only
    | tighten these values. Guardian and student defaults are applied when
    | those portals ship in PH-04.
    |
    */
    'session' => [
        'idle_minutes' => [
            'staff' => (int) env('SECURITY_SESSION_IDLE_STAFF', 30),
            'sensitive' => (int) env('SECURITY_SESSION_IDLE_SENSITIVE', 15),
            'platform' => (int) env('SECURITY_SESSION_IDLE_PLATFORM', 15),
        ],
        'absolute_hours' => [
            'staff' => (int) env('SECURITY_SESSION_ABSOLUTE_STAFF', 12),
            'platform' => (int) env('SECURITY_SESSION_ABSOLUTE_PLATFORM', 8),
        ],
    ],
];
