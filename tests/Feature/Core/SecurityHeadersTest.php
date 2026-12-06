<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Http\Middleware\SecurityHeaders;

beforeEach(function (): void {
    Route::get('/_test/security/layout', function () {
        return response()->view('errors.404', [
            'message' => 'Not found',
            'code' => 'core.not_found',
            'correlationId' => request()->attributes->get('correlation_id'),
        ]);
    })->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);

    Route::get('/_test/security/payment-page', function (Request $request) {
        SecurityHeaders::appendDirective($request, 'form-action', 'https://sandbox.jazzcash.com.pk');

        return response('payment page');
    });

    Route::get('/_test/security/plain', fn () => response('plain'));
});

it('sets every configured security header and matches the CSP nonce with Vite script tags', function (): void {
    $response = $this->get('/_test/security/layout');

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

    $csp = (string) $response->headers->get('Content-Security-Policy');
    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("img-src 'self' data: blob:")
        ->toContain("connect-src 'self'")
        ->toContain("font-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("form-action 'self'")
        ->toContain("base-uri 'none'")
        ->toContain("object-src 'none'")
        ->toContain('report-uri /csp-reports');

    expect(preg_match("/script-src 'self' 'nonce-([^']+)'/", $csp, $scriptMatch))->toBe(1);
    expect(preg_match("/style-src 'self' 'nonce-([^']+)'/", $csp, $styleMatch))->toBe(1);

    $nonce = $scriptMatch[1];
    expect($styleMatch[1])->toBe($nonce);

    $html = $response->getContent();
    expect($html)->not->toBeFalse();

    preg_match_all('/<script\b[^>]*\bnonce="([^"]+)"/i', (string) $html, $viteScriptNonces);
    expect($viteScriptNonces[1])->not->toBeEmpty();

    foreach ($viteScriptNonces[1] as $tagNonce) {
        expect($tagNonce)->toBe($nonce);
    }
});

it('allows per-request CSP directive additions on payment pages without leaking to other requests', function (): void {
    $payment = $this->get('/_test/security/payment-page');
    $payment->assertOk();
    expect((string) $payment->headers->get('Content-Security-Policy'))
        ->toContain("form-action 'self' https://sandbox.jazzcash.com.pk");

    $plain = $this->get('/_test/security/plain');
    $plain->assertOk();
    expect((string) $plain->headers->get('Content-Security-Policy'))
        ->toContain("form-action 'self'")
        ->not->toContain('sandbox.jazzcash.com.pk');
});

it('applies HSTS preload only on the production root domain and omits HSTS on ADMS host', function (): void {
    $rootDomain = (string) config('darsora.root_domain');
    $admsHost = (string) config('darsora.hosts.adms');

    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        $rootResponse = $this->get("https://{$rootDomain}/up");
        $rootResponse->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');

        $subResponse = $this->get("https://cityschool.{$rootDomain}/up");
        $subResponse->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        $admsResponse = $this->get("http://{$admsHost}/up");
        $admsResponse->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

it('sets security headers on tenant, platform, hooks, and api hosts', function (): void {
    $hosts = [
        'cityschool.'.(string) config('darsora.root_domain'),
        (string) config('darsora.hosts.platform'),
        (string) config('darsora.hosts.hooks'),
        (string) config('darsora.hosts.api'),
    ];

    foreach ($hosts as $host) {
        $response = $this->get("https://{$host}/_test/security/plain");
        $response->assertOk()
            ->assertHeader('Content-Security-Policy')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()')
            ->assertHeader('Strict-Transport-Security');
    }
});

it('stores aggregate counts only on the rate-limited CSP report route', function (): void {
    Cache::flush();

    $payload = json_encode([
        'csp-report' => [
            'violated-directive' => 'script-src https://evil.example/payload.js?secret=leak',
            'blocked-uri' => 'https://evil.example/payload.js?secret=leak',
        ],
    ], JSON_THROW_ON_ERROR);

    $response = $this->call(
        'POST',
        route('core.csp_reports.store', [], false),
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/csp-report'],
        $payload,
    );

    $response->assertNoContent();

    $bucket = now('UTC')->format('Y-m-d-H');
    expect((int) Cache::get("csp_reports:total:{$bucket}"))->toBe(1)
        ->and((int) Cache::get("csp_reports:directive:script-src:{$bucket}"))->toBe(1);
});
