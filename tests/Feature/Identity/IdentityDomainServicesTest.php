<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Contracts\TenantHostResolver;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Actions\RegisterTrustedDevice;
use Modules\Identity\Adapters\LogOtpDelivery;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\PasswordResetMail;
use Modules\Identity\Queries\EffectivePermissionsQuery;
use Modules\Identity\Services\ActivationLink;
use Modules\Identity\Services\OtpService;
use Modules\Platform\Services\PrimaryTenantHost;
use Tests\Support\CaptureOtpDelivery;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    Mail::fake();
    $this->captureOtp = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $this->captureOtp);
    $this->app->forgetInstance(OtpService::class);
    $this->app->forgetInstance(RegisterTrustedDevice::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('registers trusted devices from OTP confirmation and reuses matching fingerprints', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'trusted@alpha.darsora.test',
        'mobile_e164' => null,
    ]);

    $request = Request::create('/trusted-device', 'POST', [], [], [], [
        'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0',
    ]);

    $capture = $this->captureOtp;

    $device = inTenant($fixture->orgA, function () use ($user, $request, $capture) {
        /** @var OtpService $otp */
        $otp = app(OtpService::class);
        $issued = $otp->issue((string) $user->email, OtpPurpose::TrustedDevice, $user);
        expect($issued['issued'])->toBeTrue();

        $code = $capture->lastCode;
        expect($capture->sent)->toHaveCount(1)
            ->and($code)->not->toBeNull();

        $action = new RegisterTrustedDevice($otp);

        return $action->execute(
            $request,
            $user,
            'device-token-1',
            (string) $code,
        );
    });

    expect($device->device_name)->toBe('Chrome')
        ->and($device->platform)->toBe('windows')
        ->and($device->revoked_at)->toBeNull();

    Carbon::setTestNow(CarbonImmutable::now()->addMinute());

    $again = inTenant($fixture->orgA, function () use ($user, $request, $capture) {
        /** @var OtpService $otp */
        $otp = app(OtpService::class);
        $issued = $otp->issue((string) $user->email, OtpPurpose::TrustedDevice, $user);
        expect($issued['issued'])->toBeTrue();

        $action = new RegisterTrustedDevice($otp);

        return $action->execute(
            $request,
            $user,
            'device-token-1',
            (string) $capture->lastCode,
        );
    });

    expect($again->id)->toBe($device->id)
        ->and($again->last_used_at?->greaterThan($device->last_used_at))->toBeTrue();
});

it('rejects trusted device registration without a destination or valid OTP', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => null,
        'mobile_e164' => null,
    ]);

    $request = Request::create('/trusted-device', 'POST', [], [], [], [
        'HTTP_USER_AGENT' => 'Mozilla/5.0 Firefox/120.0',
    ]);

    expect(static fn () => app(RegisterTrustedDevice::class)->execute($request, $user, 'token', '123456'))
        ->toThrow(DomainRuleViolation::class, __('identity::errors.trusted_device_destination_missing'));

    $user->forceFill(['email' => 'otp-user@alpha.darsora.test'])->save();

    expect(static fn () => app(RegisterTrustedDevice::class)->execute($request, $user, 'token', '123456'))
        ->toThrow(DomainRuleViolation::class, __('identity::errors.otp_invalid'));
});

it('builds effective permission rows with role and override sources', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Visible for effective query',
        );
    });

    $rows = app(EffectivePermissionsQuery::class)->forUser($user, $branch->id);

    expect($rows)->not->toBeEmpty();

    $match = collect($rows)->firstWhere('key', 'identity.user.view');
    expect($match)->not->toBeNull()
        ->and($match['source'])->toContain(__('identity::screens.effective_permissions.source_override'));
});

it('logs OTP delivery in non-production environments and blocks production use', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'otp-log@alpha.darsora.test',
    ]);

    $logged = false;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
        if ($event->level === 'info' && str_contains($event->message, '[DEV-ONLY] OTP issued')) {
            $logged = true;
        }
    });

    $this->app->instance(TenantHostResolver::class, new PrimaryTenantHost);
    $delivery = app(LogOtpDelivery::class);
    $delivery->send(
        destination: (string) $user->email,
        code: '123456',
        purpose: OtpPurpose::Activation,
        channel: OtpChannel::Email,
        user: $user,
    );

    expect($logged)->toBeTrue();

    $passwordLogged = false;
    Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$passwordLogged): void {
        if ($event->level === 'info' && str_contains($event->message, '[DEV-ONLY] Password changed notice')) {
            $passwordLogged = true;
        }
    });

    $delivery->send(
        destination: (string) $user->email,
        code: '999999',
        purpose: OtpPurpose::PasswordChanged,
        channel: OtpChannel::Sms,
        user: $user,
    );

    expect($passwordLogged)->toBeTrue();

    $this->app['env'] = 'production';
    expect(static fn () => $delivery->send(
        destination: (string) $user->email,
        code: '123456',
        purpose: OtpPurpose::Activation,
        channel: OtpChannel::Email,
        user: $user,
    ))->toThrow(DomainRuleViolation::class, __('identity::errors.otp_log_delivery_forbidden'));

    $this->app['env'] = 'testing';
});

it('builds activation links from the primary tenant host', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    config(['app.url' => 'http://darsora.test:8099']);
    $this->app->instance(TenantHostResolver::class, new PrimaryTenantHost);

    $link = app(ActivationLink::class)->forUser($user);
    expect($link)->toBe('http://'.$fixture->tenantA['domain']->domain.':8099/otp')
        ->and(app(ActivationLink::class)->forUser(null))->toBeNull();
});

it('prunes stale OTP rows through the console command', function (): void {
    $fixture = TwoTenantFixture::create();
    $destination = 'prune-me@alpha.darsora.test';
    /** @var OtpService $otp */
    $otp = app(OtpService::class);

    OneTimePassword::query()->create([
        'organization_id' => $fixture->orgA->id,
        'user_id' => null,
        'channel' => OtpChannel::Email,
        'destination' => $destination,
        'purpose' => OtpPurpose::Activation,
        'code_hash' => $otp->hashCode($destination, OtpPurpose::Activation, '111111'),
        'attempts' => 0,
        'expires_at' => CarbonImmutable::now()->subDays(3),
        'consumed_at' => null,
        'ip_address' => '127.0.0.1',
        'created_at' => CarbonImmutable::now()->subDays(3),
    ]);

    expect(OneTimePassword::query()->where('destination', $destination)->exists())->toBeTrue();

    $this->artisan('identity:prune-otps')->assertSuccessful();

    expect(OneTimePassword::query()->where('destination', $destination)->exists())->toBeFalse();
});

it('exposes OTP channel labels and password reset mail metadata', function (): void {
    expect(OtpChannel::Email->label())->toBe(__('identity::enums.otp_channel.email'))
        ->and(OtpChannel::Sms->label())->toBe(__('identity::enums.otp_channel.sms'));

    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    $mailable = new PasswordResetMail($user, 'https://example.test/reset');
    expect($mailable->envelope()->subject)->toBe(__('identity::mail.password_reset.subject', [
        'product' => config('darsora.product_name'),
    ]))
        ->and($mailable->content()->markdown)->toBe('identity::mail.password-reset')
        ->and($mailable->content()->with['resetUrl'])->toBe('https://example.test/reset');
});

it('detects browser families when naming trusted devices', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'ua-test@alpha.darsora.test',
        'mobile_e164' => null,
    ]);

    $agents = [
        'Mozilla/5.0 Firefox/120.0' => 'Firefox',
        'Mozilla/5.0 (Macintosh) Safari/605.1.15' => 'Safari',
        'Mozilla/5.0 Chrome/120.0 Edg/120.0' => 'Edge',
        'Mozilla/5.0 CustomBot/1.0' => 'Unknown browser',
    ];

    $capture = $this->captureOtp;

    foreach ($agents as $agent => $expectedName) {
        Carbon::setTestNow(CarbonImmutable::now()->addMinutes(2));

        inTenant($fixture->orgA, function () use ($user, $agent, $expectedName, $capture): void {
            /** @var OtpService $otp */
            $otp = app(OtpService::class);
            $issued = $otp->issue((string) $user->email, OtpPurpose::TrustedDevice, $user);
            expect($issued['issued'])->toBeTrue();

            $request = Request::create('/', 'POST', [], [], [], ['HTTP_USER_AGENT' => $agent]);
            $action = new RegisterTrustedDevice($otp);
            $device = $action->execute(
                $request,
                $user,
                'token-'.$expectedName,
                (string) $capture->lastCode,
            );
            expect($device->device_name)->toBe($expectedName);
        });
    }
});
