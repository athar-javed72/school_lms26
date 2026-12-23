<?php

declare(strict_types=1);

use Modules\Notification\Services\SmsSegmentCounter;

it('counts GSM-7 and Unicode SMS segments across all boundaries', function (): void {
    $counter = new SmsSegmentCounter;

    expect($counter->count(''))->toBe([
        'segments' => 0,
        'charset' => 'gsm7',
        'length' => 0,
        'per_part' => 160,
    ]);

    expect($counter->count(str_repeat('A', 160)))->toBe([
        'segments' => 1,
        'charset' => 'gsm7',
        'length' => 160,
        'per_part' => 160,
    ]);

    expect($counter->count(str_repeat('A', 161)))->toBe([
        'segments' => 2,
        'charset' => 'gsm7',
        'length' => 161,
        'per_part' => 153,
    ]);

    expect($counter->count(str_repeat('A', 306)))->toBe([
        'segments' => 2,
        'charset' => 'gsm7',
        'length' => 306,
        'per_part' => 153,
    ]);

    expect($counter->count(str_repeat('A', 307)))->toBe([
        'segments' => 3,
        'charset' => 'gsm7',
        'length' => 307,
        'per_part' => 153,
    ]);

    // GSM extension characters (€, {, }) take 2 septets each without switching to Unicode.
    expect($counter->count(str_repeat('A', 158).'€'))->toBe([
        'segments' => 1,
        'charset' => 'gsm7',
        'length' => 160,
        'per_part' => 160,
    ]);

    expect($counter->count(str_repeat('A', 159).'€'))->toBe([
        'segments' => 2,
        'charset' => 'gsm7',
        'length' => 161,
        'per_part' => 153,
    ]);

    expect($counter->count(str_repeat('ا', 70)))->toBe([
        'segments' => 1,
        'charset' => 'unicode',
        'length' => 70,
        'per_part' => 70,
    ]);

    expect($counter->count(str_repeat('ا', 71)))->toBe([
        'segments' => 2,
        'charset' => 'unicode',
        'length' => 71,
        'per_part' => 67,
    ]);

    // Urdu OTP template rendered with product + code + minutes -> 2 Unicode segments.
    $urduOtp = 'آپ کا Darsora تصدیقی کوڈ 482913 ہے۔ یہ 5 منٹ میں ختم ہو جائے گا۔ کسی کو نہ بتائیں۔';
    $otpCount = $counter->count($urduOtp);

    expect($otpCount['charset'])->toBe('unicode')
        ->and($otpCount['length'])->toBeGreaterThan(70)
        ->and($otpCount['segments'])->toBe(2)
        ->and($otpCount['per_part'])->toBe(67);
});
