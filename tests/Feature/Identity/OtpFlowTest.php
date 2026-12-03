<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Models\User;
use Modules\Identity\Services\OtpService;
use Modules\Organization\Enums\OrganizationStatus;
use Tests\Support\CaptureOtpDelivery;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Mail::fake();
    $this->captureOtp = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $this->captureOtp);
});

it('returns the same OTP request response for known and unknown destinations', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'otp-known@alpha.darsora.test',
    ]);

    $this->get("http://{$host}/otp");

    $known = $this->post("http://{$host}/otp", ['destination' => (string) $user->email]);
    $unknown = $this->post("http://{$host}/otp", ['destination' => 'ghost@alpha.darsora.test']);

    $known->assertRedirect(route('auth.otp.verify.show', absolute: false))
        ->assertSessionHas('status', __('identity::auth.otp.sent'));
    $unknown->assertRedirect(route('auth.otp.verify.show', absolute: false))
        ->assertSessionHas('status', __('identity::auth.otp.sent'));

    expect($this->captureOtp->sent)->toHaveCount(1);
});

it('verifies an OTP once and rejects expired or over-attempt codes', function (): void {
    /** @var OtpService $otp */
    $otp = app(OtpService::class);
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'mobile_e164' => '+923009998877',
    ]);

    inTenant($fixture->orgA, static function () use ($otp, $user): void {
        $result = $otp->issue((string) $user->mobile_e164, OtpPurpose::Activation, $user);
        expect($result['issued'])->toBeTrue();
    });

    $code = $this->captureOtp->lastCode;
    expect($code)->not->toBeNull();

    expect($otp->verify((string) $user->mobile_e164, OtpPurpose::Activation, (string) $code))->toBeTrue()
        ->and($otp->verify((string) $user->mobile_e164, OtpPurpose::Activation, (string) $code))->toBeFalse();

    $destination = 'expired@alpha.darsora.test';
    OneTimePassword::query()->create([
        'organization_id' => $fixture->orgA->id,
        'user_id' => $user->id,
        'channel' => OtpChannel::Email,
        'destination' => $destination,
        'purpose' => OtpPurpose::Activation,
        'code_hash' => $otp->hashCode($destination, OtpPurpose::Activation, '111111'),
        'attempts' => 0,
        'expires_at' => CarbonImmutable::now()->subMinute(),
        'consumed_at' => null,
        'ip_address' => '127.0.0.1',
        'created_at' => CarbonImmutable::now()->subMinutes(10),
    ]);

    expect($otp->verify($destination, OtpPurpose::Activation, '111111'))->toBeFalse();

    OneTimePassword::query()->create([
        'organization_id' => $fixture->orgA->id,
        'user_id' => $user->id,
        'channel' => OtpChannel::Email,
        'destination' => 'maxed@alpha.darsora.test',
        'purpose' => OtpPurpose::Activation,
        'code_hash' => $otp->hashCode('maxed@alpha.darsora.test', OtpPurpose::Activation, '222222'),
        'attempts' => OtpService::MAX_ATTEMPTS,
        'expires_at' => CarbonImmutable::now()->addMinutes(3),
        'consumed_at' => null,
        'ip_address' => '127.0.0.1',
        'created_at' => CarbonImmutable::now(),
    ]);

    expect($otp->verify('maxed@alpha.darsora.test', OtpPurpose::Activation, '222222'))->toBeFalse();
});

it('enforces resend and hourly OTP send limits', function (): void {
    /** @var OtpService $otp */
    $otp = app(OtpService::class);
    $destination = 'limit@alpha.darsora.test';

    $first = $otp->issue($destination, OtpPurpose::Activation);
    expect($first['issued'])->toBeTrue();

    $second = $otp->issue($destination, OtpPurpose::Activation);
    expect($second['issued'])->toBeFalse()
        ->and($second['retry_after'])->toBeGreaterThan(0);

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(OtpService::RESEND_SECONDS + 1));
    $third = $otp->issue($destination, OtpPurpose::Activation);
    expect($third['issued'])->toBeTrue();

    for ($i = 0; $i < OtpService::MAX_SENDS_PER_HOUR - 2; $i++) {
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(OtpService::RESEND_SECONDS + 1));
        $otp->issue($destination, OtpPurpose::Activation);
    }

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(OtpService::RESEND_SECONDS + 1));
    expect(static fn () => $otp->issue($destination, OtpPurpose::Activation))
        ->toThrow(DomainRuleViolation::class);

    CarbonImmutable::setTestNow();
});

it('stores distinct HMAC hashes for the same code on different destinations', function (): void {
    /** @var OtpService $otp */
    $otp = app(OtpService::class);

    $hashA = $otp->hashCode('one@example.test', OtpPurpose::Activation, '123456');
    $hashB = $otp->hashCode('two@example.test', OtpPurpose::Activation, '123456');

    expect($hashA)->not->toBe($hashB)
        ->and($hashA)->toHaveLength(64);
});

it('skips OTP delivery for inactive users and suspended organizations with a uniform response', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $inactive = User::factory()->inOrganization($fixture->orgA)->inactive()->create([
        'email' => 'inactive-otp@alpha.darsora.test',
    ]);

    $this->get("http://{$host}/otp");
    $inactiveResponse = $this->post("http://{$host}/otp", ['destination' => (string) $inactive->email]);
    $unknownResponse = $this->post("http://{$host}/otp", ['destination' => 'ghost-skip@alpha.darsora.test']);

    $inactiveResponse->assertRedirect(route('auth.otp.verify.show', absolute: false))
        ->assertSessionHas('status', __('identity::auth.otp.sent'));
    $unknownResponse->assertRedirect(route('auth.otp.verify.show', absolute: false))
        ->assertSessionHas('status', __('identity::auth.otp.sent'));

    expect($this->captureOtp->sent)->toHaveCount(0);

    $fixture->orgA->forceFill(['status' => OrganizationStatus::Suspended])->save();
    $activeOnSuspended = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'active-on-suspended@alpha.darsora.test',
    ]);

    $this->captureOtp->reset();
    $this->post("http://{$host}/otp", ['destination' => (string) $activeOnSuspended->email])
        ->assertRedirect(route('auth.otp.verify.show', absolute: false))
        ->assertSessionHas('status', __('identity::auth.otp.sent'));

    expect($this->captureOtp->sent)->toHaveCount(0);
});
