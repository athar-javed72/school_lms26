<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Services\Formatting;
use Tests\TestCase;

uses(TestCase::class);

it('wraps Urdu date, datetime, and time in RTL bdi isolates while keeping compact dates and English dates LTR', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 09:55:00', 'UTC'));
    $now = CarbonImmutable::now();

    $urDate = Formatting::renderDate($now, 'date', 'Asia/Karachi', 'ur')->toHtml();
    $urDateTime = Formatting::renderDate($now, 'datetime', 'Asia/Karachi', 'ur')->toHtml();
    $urTime = Formatting::renderDate($now, 'time', 'Asia/Karachi', 'ur')->toHtml();
    $urCompact = Formatting::renderDate($now, 'compact', 'Asia/Karachi', 'ur')->toHtml();
    $enDate = Formatting::renderDate($now, 'date', 'Asia/Karachi', 'en')->toHtml();
    $enDateTime = Formatting::renderDate($now, 'datetime', 'Asia/Karachi', 'en')->toHtml();

    expect($urDate)->toContain('<bdi dir="rtl"')->toContain('دسمبر')->toContain('2026')->toContain('</bdi>')
        ->and($urDateTime)->toContain('<bdi dir="rtl"')->toContain('دسمبر')->toContain('2026')->toContain('</bdi>')
        ->and($urTime)->toContain('<bdi dir="rtl"')->toContain('</bdi>')
        ->and($urCompact)->toContain('<bdi dir="ltr"')->toContain('06/12/2026')
        ->and($enDate)->toContain('<bdi dir="ltr"')->toContain('6 Dec 2026')
        ->and($enDateTime)->toContain('<bdi dir="ltr"')->toContain('6 Dec 2026');
});

it('does not wrap the not-set label in bdi', function (): void {
    $html = Formatting::renderDate(null)->toHtml();

    expect($html)->not->toContain('<bdi')
        ->and($html)->toBe(e(__('ui.not_set')));
});
