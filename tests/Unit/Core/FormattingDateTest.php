<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Services\Formatting;
use Tests\TestCase;

uses(TestCase::class);

it('wraps rendered dates in an LTR bdi isolate', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 09:55:00', 'UTC'));

    $html = Formatting::renderDate(CarbonImmutable::now(), 'datetime', 'Asia/Karachi', 'ur')->toHtml();

    expect($html)->toContain('<bdi dir="ltr"')
        ->and($html)->toContain('</bdi>')
        ->and($html)->toContain('2026');
});

it('does not wrap the not-set label in bdi', function (): void {
    $html = Formatting::renderDate(null)->toHtml();

    expect($html)->not->toContain('<bdi')
        ->and($html)->toBe(e(__('ui.not_set')));
});
