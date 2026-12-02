<?php

declare(strict_types=1);

use Modules\Core\Services\PiiMasker;
use Tests\TestCase;

uses(TestCase::class);

it('masks CNIC into 5-7-1 shape', function (): void {
    $masker = app(PiiMasker::class);

    expect($masker->maskCnic('3520212345678'))->toBe('35202-•••••••-8')
        ->and($masker->maskCnic('35202-1234567-8'))->toBe('35202-•••••••-8');
});

it('masks phone numbers into 4-5-2 shape', function (): void {
    $masker = app(PiiMasker::class);

    expect($masker->maskPhone('03001234567'))->toBe('0300 •••••67')
        ->and($masker->maskPhone('+92 300 123 4567'))->toBe('9230 •••••67');
});
