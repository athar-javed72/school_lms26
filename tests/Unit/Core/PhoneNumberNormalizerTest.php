<?php

declare(strict_types=1);

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PhoneNumberNormalizer;
use Tests\TestCase;

uses(TestCase::class);

it('normalizes Pakistani mobile numbers to E.164 and national display format', function (string $input): void {
    $normalizer = new PhoneNumberNormalizer;

    expect($normalizer->isValid($input))->toBeTrue()
        ->and($normalizer->toE164($input))->toBe('+923001234567')
        ->and($normalizer->formatDisplay($input))->toBe('0300 1234567');
})->with([
    'local without dashes' => ['03001234567'],
    'international E.164' => ['+923001234567'],
    'local with dash' => ['0300-1234567'],
    'local with space' => ['0300 1234567'],
]);

it('rejects invalid phone numbers', function (string $invalid): void {
    $normalizer = new PhoneNumberNormalizer;

    expect($normalizer->isValid($invalid))->toBeFalse();

    expect(fn (): string => $normalizer->toE164($invalid))
        ->toThrow(DomainRuleViolation::class);
})->with([
    'empty' => [''],
    'too short' => ['12345'],
    'letters' => ['not-a-phone'],
    'too long' => ['030012345678901'],
]);
