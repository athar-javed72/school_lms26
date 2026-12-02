<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('records login_events with masked identifiers for Laravel Login, Failed, Logout, PasswordReset, and Lockout events', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'principal@alpha.darsora.test',
        'mobile_e164' => '+923001234567',
        'preferred_portal' => 'app',
    ]);

    $request = Request::create('/login', 'POST', ['identifier' => '+923001234567'], [], [], [
        'REMOTE_ADDR' => '10.20.30.40',
        'HTTP_USER_AGENT' => 'Mozilla/5.0 TestAgent',
    ]);
    app()->instance('request', $request);

    inTenant($fixture->orgA, static function () use ($user, $fixture): void {
        Tenancy::current()->portal = 'app';

        event(new Login('web', $user, false));
        event(new Failed('web', $user, ['email' => 'principal@alpha.darsora.test']));
        event(new Logout('web', $user));
        event(new PasswordReset($user));

        $lockoutRequest = Request::create('/login', 'POST', ['identifier' => '03009876543'], [], [], [
            'REMOTE_ADDR' => '10.20.30.41',
            'HTTP_USER_AGENT' => 'LockoutAgent/1.0',
        ]);
        event(new Lockout($lockoutRequest));

        /** @var LoginEvent|null $loginRow */
        $loginRow = LoginEvent::query()->where('event', LoginEventType::LoginSucceeded->value)->first();
        expect($loginRow)->not->toBeNull()
            ->and($loginRow->organization_id)->toBe($fixture->orgA->id)
            ->and($loginRow->user_id)->toBe($user->id)
            ->and($loginRow->identifier_masked)->toBe('*********567')
            ->and($loginRow->portal)->toBe('app')
            ->and($loginRow->ip_address)->toBe('10.20.30.40');

        /** @var LoginEvent|null $failedRow */
        $failedRow = LoginEvent::query()->where('event', LoginEventType::LoginFailed->value)->first();
        expect($failedRow)->not->toBeNull()
            ->and($failedRow->identifier_masked)->toBe('p***@alpha.darsora.test');

        /** @var LoginEvent|null $logoutRow */
        $logoutRow = LoginEvent::query()->where('event', LoginEventType::Logout->value)->first();
        expect($logoutRow)->not->toBeNull()
            ->and($logoutRow->user_id)->toBe($user->id);

        /** @var LoginEvent|null $resetRow */
        $resetRow = LoginEvent::query()->where('event', LoginEventType::PasswordReset->value)->first();
        expect($resetRow)->not->toBeNull()
            ->and($resetRow->user_id)->toBe($user->id);

        /** @var LoginEvent|null $lockoutRow */
        $lockoutRow = LoginEvent::query()->where('event', LoginEventType::Lockout->value)->first();
        expect($lockoutRow)->not->toBeNull()
            ->and($lockoutRow->identifier_masked)->toBe('********543')
            ->and($lockoutRow->ip_address)->toBe('10.20.30.41');
    });
});

it('records tenant mismatch and impersonation events through the LoginEventRecorder contract', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'username' => 'headmaster',
    ]);

    /** @var LoginEventRecorder $recorder */
    $recorder = app(LoginEventRecorder::class);

    $recorder->record(new LoginEventEntry(
        event: LoginEventType::TenantMismatch,
        organizationId: $fixture->orgB->id,
        userId: $user->id,
        identifier: 'headmaster',
        portal: 'app',
        ipAddress: '192.168.1.50',
        userAgent: 'TestAgent/2.0',
    ));

    $recorder->record(new LoginEventEntry(
        event: LoginEventType::ImpersonationStarted,
        organizationId: $fixture->orgA->id,
        userId: $user->id,
        identifier: 'ops@darsora.test',
        portal: 'app',
        ipAddress: '192.168.1.51',
        userAgent: 'PlatformAgent/1.0',
    ));

    $mismatch = LoginEvent::query()->where('event', LoginEventType::TenantMismatch->value)->first();
    $impersonation = LoginEvent::query()->where('event', LoginEventType::ImpersonationStarted->value)->first();

    expect($mismatch)->not->toBeNull()
        ->and($mismatch->identifier_masked)->toBe('h***')
        ->and($impersonation)->not->toBeNull()
        ->and($impersonation->identifier_masked)->toBe('o***@darsora.test');
});
