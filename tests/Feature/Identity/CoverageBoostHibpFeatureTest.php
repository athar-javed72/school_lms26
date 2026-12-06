<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Modules\Identity\Adapters\HibpBreachedPasswordChecker;
use Modules\Identity\Contracts\BreachedPasswordChecker;

it('detects compromised and clean passwords through the HIBP range API', function (): void {
    $leakedPassword = 'HibpFeatureLeak-99!';
    $safePassword = 'HibpFeatureSafe-Unique-88!';
    $hash = strtoupper(sha1($leakedPassword));
    $prefix = substr($hash, 0, 5);
    $suffix = substr($hash, 5);

    Http::fake([
        "https://api.pwnedpasswords.com/range/{$prefix}" => Http::response("{$suffix}:404", 200),
        'https://api.pwnedpasswords.com/range/*' => Http::response("DEADBEEF:1\r\n", 200),
    ]);

    $this->app->instance(BreachedPasswordChecker::class, new HibpBreachedPasswordChecker);
    $checker = app(BreachedPasswordChecker::class);

    expect($checker->isCompromised($leakedPassword))->toBeTrue()
        ->and($checker->isCompromised($safePassword))->toBeFalse();

    Http::assertSentCount(2);
});

it('treats transport failures as unreachable for HIBP checks', function (): void {
    Http::fake([
        'https://api.pwnedpasswords.com/range/*' => Http::response('', 500),
    ]);

    $this->app->instance(BreachedPasswordChecker::class, new HibpBreachedPasswordChecker);

    expect(app(BreachedPasswordChecker::class)->isCompromised('AnyPassword-123!'))->toBeNull();
});
