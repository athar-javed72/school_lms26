<?php

declare(strict_types=1);

it('stores W-08 role editor PNG captures for English and Urdu at 1280px and 360px', function (): void {
    $dir = base_path('docs/agent/reports/screenshots');

    foreach (['en', 'ur'] as $locale) {
        foreach ([1280, 360] as $width) {
            $path = "{$dir}/P01.3-w08-{$locale}-{$width}.png";

            expect(is_file($path))->toBeTrue("Missing W-08 screenshot [{$path}].")
                ->and(filesize($path))->toBeGreaterThan(10_000);
        }

        expect(is_file("{$dir}/P01.3-w08-{$locale}.html"))->toBeFalse();
    }
});
