<?php

declare(strict_types=1);

it('stores P01.4 auth PNG captures for English and Urdu at 1280px and 360px', function (): void {
    $dir = base_path('docs/agent/reports/screenshots');
    $screens = [
        'login',
        'otp-request',
        'otp-verify',
        'password-request',
        'password-reset',
        'two-factor-challenge',
        'two-factor-qr',
        'two-factor-recovery',
    ];

    foreach ($screens as $screen) {
        foreach (['en', 'ur'] as $locale) {
            foreach ([1280, 360] as $width) {
                $path = "{$dir}/P01.4-{$screen}-{$locale}-{$width}.png";

                expect(is_file($path))->toBeTrue("Missing auth screenshot [{$path}].")
                    ->and(filesize($path))->toBeGreaterThan(5_000);
            }
        }
    }
});
