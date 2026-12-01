<?php

declare(strict_types=1);

it('returns 403 for the Horizon dashboard in non-local environments', function (): void {
    expect(app()->environment())->toBe('testing');

    $this->get('/horizon')->assertForbidden();
    $this->getJson('/horizon/api/stats')->assertForbidden();

    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        $this->get('/horizon')->assertForbidden();
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});
