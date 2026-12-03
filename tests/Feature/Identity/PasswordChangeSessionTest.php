<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Enums\LoginEventType;
use Modules\Identity\Actions\ForcePasswordChange;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Services\OrganizationPasswordBroker;
use Modules\Identity\Services\OtpService;
use Tests\Support\CaptureOtpDelivery;
use Tests\Support\TwoTenantFixture;

function insertOtherSession(User $user, string $sessionId = 'other-session-abc'): string
{
    DB::table('sessions')->insert([
        'id' => $sessionId,
        'organization_id' => $user->organization_id,
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PHPUnit Other Session',
        'payload' => base64_encode('payload'),
        'last_activity' => time(),
    ]);

    return $sessionId;
}

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
    $this->captureOtp = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $this->captureOtp);
    Http::fake([
        'https://api.pwnedpasswords.com/range/*' => Http::response("00000\n", 200),
    ]);
});

it('revokes other sessions and remember tokens after self-service password change', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $user->forceFill([
        'password' => Hash::make('CurrentPass123!'),
        'remember_token' => $oldRemember = Str::random(60),
    ])->save();

    $otherSession = insertOtherSession($user);

    $this->put("http://{$host}/app/identity/password", [
        'current_password' => 'CurrentPass123!',
        'password' => 'BrandNewPass123!',
        'password_confirmation' => 'BrandNewPass123!',
    ])->assertRedirect();

    expect(DB::table('sessions')->where('id', $otherSession)->exists())->toBeFalse()
        ->and(auth()->id())->toBe($user->id);

    $user->refresh();
    expect($user->remember_token)->not->toBe($oldRemember)
        ->and(Auth::getProvider()->retrieveByToken($user->getAuthIdentifier(), $oldRemember))->toBeNull();

    expect(LoginEvent::query()->where('event', LoginEventType::PasswordChanged->value)->where('user_id', $user->id)->exists())->toBeTrue();
    expect(collect($this->captureOtp->sent)->contains(fn (array $row): bool => $row['purpose'] === OtpPurpose::PasswordChanged))->toBeTrue();
});

it('revokes all sessions after password reset via broker', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'reset-sessions@alpha.darsora.test',
        'remember_token' => $oldRemember = Str::random(60),
    ]);
    $otherSession = insertOtherSession($user);

    /** @var OrganizationPasswordBroker $broker */
    $broker = app(OrganizationPasswordBroker::class);
    $token = inTenant($fixture->orgA, static fn () => $broker->createToken($user, OtpChannel::Email));

    $this->post("http://{$host}/password/reset", [
        'token' => $token,
        'password' => 'ResetSecure1234!',
        'password_confirmation' => 'ResetSecure1234!',
    ])->assertRedirect();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    $user->refresh();
    expect($user->remember_token)->not->toBe($oldRemember)
        ->and(Auth::getProvider()->retrieveByToken($user->getAuthIdentifier(), $oldRemember))->toBeNull();
    expect(DB::table('sessions')->where('id', $otherSession)->exists())->toBeFalse();
});

it('revokes other sessions after OTP password set', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'otp-sessions@alpha.darsora.test',
        'remember_token' => $oldRemember = Str::random(60),
    ]);
    $otherSession = insertOtherSession($user);

    /** @var OtpService $otp */
    $otp = app(OtpService::class);
    inTenant($fixture->orgA, static function () use ($otp, $user): void {
        $otp->issue((string) $user->email, OtpPurpose::Activation, $user);
    });
    $code = (string) $this->captureOtp->lastCode;

    $this->withSession(['otp.destination' => $user->email])
        ->post("http://{$host}/otp/verify", [
            'destination' => $user->email,
            'code' => $code,
            'password' => 'OtpSetPass1234!',
            'password_confirmation' => 'OtpSetPass1234!',
            'login_after' => '1',
        ])->assertRedirect();

    expect(DB::table('sessions')->where('id', $otherSession)->exists())->toBeFalse();
    $user->refresh();
    expect($user->remember_token)->not->toBe($oldRemember)
        ->and(Auth::getProvider()->retrieveByToken($user->getAuthIdentifier(), $oldRemember))->toBeNull();
});

it('revokes all sessions when an admin forces a password change', function (): void {
    $fixture = TwoTenantFixture::create();
    $target = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'forced@alpha.darsora.test',
        'remember_token' => $oldRemember = Str::random(60),
    ]);
    $otherSession = insertOtherSession($target);

    app(ForcePasswordChange::class)->execute($target, 'Forced by admin for security review');

    expect(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', $otherSession)->exists())->toBeFalse();

    $target->refresh();
    expect($target->must_change_password)->toBeTrue()
        ->and($target->remember_token)->not->toBe($oldRemember)
        ->and(Auth::getProvider()->retrieveByToken($target->getAuthIdentifier(), $oldRemember))->toBeNull();
});
