<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Adapters\LogOtpDelivery;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Http\Controllers\App\SessionController;
use Modules\Identity\Http\Requests\App\DestroyOwnSessionRequest;
use Modules\Identity\Http\Requests\App\DestroyTrustedDeviceRequest;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Services\Fortify\AuthenticateUser;
use Modules\Identity\Services\OtpService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\CaptureOtpDelivery;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
    Mail::fake();
    test()->withoutMiddleware(ThrottleRequests::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function edgeAuthRequest(string $host, string $identifier, string $password = 'Password123!'): Request
{
    $request = Request::create(
        "http://{$host}/login",
        'POST',
        [
            'identifier' => $identifier,
            'password' => $password,
        ],
        server: [
            'HTTP_HOST' => $host,
            'REMOTE_ADDR' => '203.0.113.22',
        ],
    );

    app()->instance('request', $request);

    return $request;
}

it('handles empty identifiers, missing tenant context, and password rehash on login', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $authenticate = app(AuthenticateUser::class);

    Tenancy::forget();
    expect($authenticate(edgeAuthRequest($host, 'someone@alpha.darsora.test')))->toBeNull();

    Tenancy::actAs($fixture->orgA, $fixture->tenantA['branch1']);
    expect($authenticate(edgeAuthRequest($host, '')))->toBeNull();

    $weakHash = Hash::driver('bcrypt')->setRounds(4)->make('Password123!');
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'rehash-auth@alpha.darsora.test',
        'password' => $weakHash,
        'status' => UserStatus::Active,
    ]);

    $authenticated = $authenticate(edgeAuthRequest($host, (string) $user->email));
    expect($authenticated)->not->toBeNull()
        ->and(Hash::needsRehash((string) $authenticated?->fresh()->password))->toBeFalse();
});

it('writes local otp log files and refuses production log delivery', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'local-otp@alpha.darsora.test',
    ]);

    $path = storage_path('logs/dev-otp.log');
    if (is_file($path)) {
        unlink($path);
    }

    $previous = app()->environment();
    app()->detectEnvironment(static fn (): string => 'local');

    try {
        app(LogOtpDelivery::class)->send(
            'local-otp@alpha.darsora.test',
            '424242',
            OtpPurpose::Activation,
            OtpChannel::Sms,
            $user,
        );
        expect(is_file($path))->toBeTrue();
    } finally {
        app()->detectEnvironment(static function () use ($previous): string {
            return $previous;
        });
    }

    app()->detectEnvironment(static fn (): string => 'production');
    try {
        expect(static fn () => app(LogOtpDelivery::class)->send(
            'prod@example.test',
            '111111',
            OtpPurpose::Activation,
            OtpChannel::Email,
            $user,
        ))->toThrow(DomainRuleViolation::class);
    } finally {
        app()->detectEnvironment(static function () use ($previous): string {
            return $previous;
        });
    }
});

it('rejects invalid otp codes and activates via mobile without auto-login', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $capture = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $capture);

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'mobile_e164' => '+923001234567',
        'email' => 'otp-mobile@alpha.darsora.test',
    ]);

    $this->get("http://{$host}/otp");
    $this->post("http://{$host}/otp", ['destination' => (string) $user->mobile_e164])
        ->assertRedirect(route('auth.otp.verify.show', absolute: false));

    $this->withSession(['otp.destination' => $user->mobile_e164])
        ->post("http://{$host}/otp/verify", [
            'destination' => $user->mobile_e164,
            'code' => '000000',
            'password' => 'OtpSetPass1234!',
            'password_confirmation' => 'OtpSetPass1234!',
        ])->assertSessionHasErrors('code');

    /** @var OtpService $otp */
    $otp = app(OtpService::class);
    inTenant($fixture->orgA, static function () use ($otp, $user): void {
        $otp->issue((string) $user->mobile_e164, OtpPurpose::Activation, $user);
    });
    $code = (string) $capture->lastCode;

    $this->withSession(['otp.destination' => $user->mobile_e164])
        ->post("http://{$host}/otp/verify", [
            'destination' => $user->mobile_e164,
            'code' => $code,
            'password' => 'OtpSetPass1234!',
            'password_confirmation' => 'OtpSetPass1234!',
            'login_after' => '0',
        ])->assertRedirect(route('auth.login', absolute: false));

    $user->refresh();
    expect($user->mobile_verified_at)->not->toBeNull()
        ->and($user->must_change_password)->toBeFalse();
});

it('swallows otp issue limit errors with a uniform request response', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $capture = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $capture);

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'otp-limit-http@alpha.darsora.test',
    ]);

    /** @var OtpService $otp */
    $otp = app(OtpService::class);
    for ($i = 0; $i < OtpService::MAX_SENDS_PER_HOUR; $i++) {
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(OtpService::RESEND_SECONDS + 1));
        inTenant($fixture->orgA, static function () use ($otp, $user): void {
            $otp->issue((string) $user->email, OtpPurpose::Activation, $user);
        });
    }

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(OtpService::RESEND_SECONDS + 1));
    $this->get("http://{$host}/otp");
    $this->post("http://{$host}/otp", ['destination' => (string) $user->email])
        ->assertRedirect(route('auth.otp.verify.show', absolute: false))
        ->assertSessionHas('status', __('identity::auth.otp.sent'));
});

it('blocks revoking the current session and revokes a trusted device from the sessions screen', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);

    $this->actingAs($user)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/app/identity/sessions")
        ->assertOk();

    $request = DestroyOwnSessionRequest::create(
        "http://{$host}/app/identity/sessions/current",
        'DELETE',
    );
    $request->setUserResolver(static fn () => $user);
    $request->setLaravelSession($session = app('session')->driver());
    $session->start();
    $current = $session->getId();
    $request->setRouteResolver(static function () use ($request, $current) {
        $route = new Route('DELETE', 'sessions/{session}', []);
        $route->bind($request);
        $route->setParameter('session', $current);

        return $route;
    });

    $response = app(SessionController::class)
        ->destroy($request, $current);
    expect($response->getSession()->get('errors')?->first('session'))->not->toBeNull();

    $device = inTenant($fixture->orgA, static function () use ($user): TrustedDevice {
        return TrustedDevice::factory()->create([
            'user_id' => $user->id,
            'organization_id' => $user->organization_id,
        ]);
    });

    $deviceRequest = DestroyTrustedDeviceRequest::create(
        "http://{$host}/app/identity/sessions/trusted-devices/{$device->uuid}",
        'DELETE',
    );
    $deviceRequest->setUserResolver(static fn () => $user);
    $deviceRequest->setLaravelSession($session);

    $revokedResponse = app(SessionController::class)
        ->destroyTrustedDevice($deviceRequest, $device);
    expect($revokedResponse->getSession()->get('toast'))->not->toBeNull()
        ->and($device->fresh()?->revoked_at)->not->toBeNull();

    $foreign = inTenant($fixture->orgA, static function () use ($fixture): TrustedDevice {
        $other = User::factory()->inOrganization($fixture->orgA)->create();

        return TrustedDevice::factory()->create([
            'user_id' => $other->id,
            'organization_id' => $fixture->orgA->id,
        ]);
    });

    expect(static fn () => app(SessionController::class)
        ->destroyTrustedDevice($deviceRequest, $foreign))
        ->toThrow(NotFoundHttpException::class);
});

it('redirects two-factor challenge show when 2fa is not enabled', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'two_factor_secret' => null,
        'two_factor_confirmed_at' => null,
    ]);

    $this->actingAs($user)
        ->get("http://{$host}/two-factor-challenge")
        ->assertRedirect();
});
