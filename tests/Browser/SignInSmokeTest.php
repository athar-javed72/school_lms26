<?php

declare(strict_types=1);

/**
 * Pest 4 browser smoke: sign-in page renders in English and Urdu with no console errors.
 * Full browser and accessibility suites arrive in later phases (D12 12.23).
 */
it('renders the platform sign-in page in English without console errors', function (): void {
    $host = (string) config('darsora.hosts.platform');

    $page = visit('/login')->withHost($host);

    $page->assertSee(__('identity::auth.login.heading', [], 'en'))
        ->assertNoJavaScriptErrors();
})->group('browser');

it('renders the platform sign-in page in Urdu without console errors', function (): void {
    $host = (string) config('darsora.hosts.platform');

    $page = visit('/login?lang=ur')->withHost($host);

    $page->assertSee(__('identity::auth.login.heading', [], 'ur'))
        ->assertNoJavaScriptErrors();
})->group('browser');
