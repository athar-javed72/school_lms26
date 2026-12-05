<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Modules\Identity\Adapters\FakeBreachedPasswordChecker;
use Modules\Identity\Adapters\HibpBreachedPasswordChecker;
use Modules\Identity\Contracts\BreachedPasswordChecker;
use Modules\Identity\Rules\PasswordPolicy;
use Tests\TestCase;

uses(TestCase::class);

it('applies minimum password lengths by user class', function (): void {
    expect(PasswordPolicy::forGuardianOrStudent()->minimumLength())->toBe(8)
        ->and(PasswordPolicy::forStaff()->minimumLength())->toBe(10)
        ->and(PasswordPolicy::forPlatform()->minimumLength())->toBe(12);
});

it('rejects a compromised password for staff and platform policies', function (): void {
    /** @var FakeBreachedPasswordChecker $checker */
    $checker = app(FakeBreachedPasswordChecker::class);
    $checker->markCompromised('LeakedPlatform12!');

    $validator = Validator::make(
        ['password' => 'LeakedPlatform12!'],
        ['password' => [PasswordPolicy::forPlatform()]],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('password'))->toContain('data leak');
});

it('fails open when the breached-password checker is unreachable and logs to security', function (): void {
    $logged = false;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
        if ($event->level === 'warning' && str_contains($event->message, 'failing open')) {
            $logged = true;
        }
    });

    /** @var FakeBreachedPasswordChecker $checker */
    $checker = app(FakeBreachedPasswordChecker::class);
    $checker->setReachable(false);

    $validator = Validator::make(
        ['password' => 'LongEnoughPlatform12'],
        ['password' => [PasswordPolicy::forPlatform()]],
    );

    expect($validator->fails())->toBeFalse()
        ->and($logged)->toBeTrue();
});

it('skips the breached-password check for guardian and student policies', function (): void {
    /** @var FakeBreachedPasswordChecker $checker */
    $checker = app(FakeBreachedPasswordChecker::class);
    $checker->markCompromised('ShortLeak');

    $validator = Validator::make(
        ['password' => 'ShortLeak'],
        ['password' => [PasswordPolicy::forGuardianOrStudent()]],
    );

    expect($validator->fails())->toBeFalse();
});

it('uses one HIBP range request and fails open without logging the hash prefix', function (): void {
    $loggedContext = null;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedContext): void {
        if ($event->level === 'warning' && str_contains($event->message, 'failing open')) {
            $loggedContext = $event->context;
        }
    });

    Http::fake([
        'https://api.pwnedpasswords.com/range/*' => Http::response('Service Unavailable', 503),
    ]);

    $this->app->instance(BreachedPasswordChecker::class, new HibpBreachedPasswordChecker);

    $password = 'UniqueHibpProbe12!';
    $prefix = strtoupper(substr(sha1($password), 0, 5));

    expect(app(BreachedPasswordChecker::class)->isCompromised($password))->toBeNull()
        ->and($loggedContext)->toBeArray()
        ->and($loggedContext)->not->toHaveKey('password')
        ->and(json_encode($loggedContext))->not->toContain($prefix)
        ->and(json_encode($loggedContext))->not->toContain($password);

    Http::assertSentCount(1);
});
