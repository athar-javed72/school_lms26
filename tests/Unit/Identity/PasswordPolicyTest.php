<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Modules\Identity\Rules\PasswordPolicy;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);

it('applies minimum password lengths by user class', function (): void {
    expect(PasswordPolicy::forGuardianOrStudent()->minimumLength())->toBe(8)
        ->and(PasswordPolicy::forStaff()->minimumLength())->toBe(10)
        ->and(PasswordPolicy::forPlatform()->minimumLength())->toBe(12);

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);

    expect(PasswordPolicy::forUser($user)->minimumLength())->toBe(12);
});

it('fails open on uncompromised checks when the breach API is unreachable and logs to security', function (): void {
    $logged = false;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
        if ($event->level === 'warning' && str_contains($event->message, 'failing open')) {
            $logged = true;
        }
    });

    Http::fake([
        'https://api.pwnedpasswords.com/range/*' => static fn () => throw new RuntimeException('HIBP unreachable'),
    ]);

    $rule = PasswordPolicy::forPlatform();
    $validator = Validator::make(
        ['password' => 'LongEnoughPlatform12'],
        ['password' => [$rule]],
    );

    expect($validator->fails())->toBeFalse()
        ->and($logged)->toBeTrue();
});
