<?php

declare(strict_types=1);

use Modules\Settings\Services\BrandingService;
use Modules\Settings\Services\OklchColor;

it('builds accent scales that pass contrast gates', function (string $hex): void {
    $scale = (new BrandingService(new OklchColor))->generate($hex);

    expect($scale->gates['g1'])->toBeGreaterThanOrEqual(4.5)
        ->and($scale->gates['g2'])->toBeGreaterThanOrEqual(4.5)
        ->and($scale->gates['g3'])->toBeGreaterThanOrEqual(3.0)
        ->and($scale->gates['g4'])->toBeGreaterThanOrEqual(12.0)
        ->and($scale->steps)->toHaveCount(11);
})->with([
    '#7A1F2B',
    '#1B5E20',
    '#F4B400',
    '#FFFF00',
    '#111111',
    '#808080',
    '#39FF14',
]);
