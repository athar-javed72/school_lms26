<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Models\PasswordResetToken;
use Modules\Identity\Models\User;
use Modules\Identity\Services\OrganizationPasswordBroker;
use Tests\Support\TwoTenantFixture;

it('issues organization-aware single-use tokens that expire and invalidate after password change', function (): void {
    $fixture = TwoTenantFixture::create();
    $hostA = $fixture->tenantA['domain']->domain;
    $hostB = $fixture->tenantB['domain']->domain;

    /** @var OrganizationPasswordBroker $broker */
    $broker = app(OrganizationPasswordBroker::class);

    $userA = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'reset@alpha.darsora.test',
    ]);

    $token = inTenant($fixture->orgA, static fn () => $broker->createToken($userA, OtpChannel::Email));

    expect($broker->validate($token, $fixture->orgA->id))->not->toBeNull()
        ->and($broker->validate($token, $fixture->orgB->id))->toBeNull()
        ->and($broker->validate($token, null))->toBeNull();

    $this->get("http://{$hostA}/password/reset/{$token}")
        ->assertOk();

    $this->post("http://{$hostA}/password/reset", [
        'token' => $token,
        'password' => 'NewSecure1234!',
        'password_confirmation' => 'NewSecure1234!',
    ])->assertRedirect();

    expect($broker->validate($token, $fixture->orgA->id))->toBeNull();

    $expiredToken = inTenant($fixture->orgA, static fn () => $broker->createToken($userA, OtpChannel::Email));
    PasswordResetToken::query()
        ->where('token_hash', hash('sha256', $expiredToken))
        ->update(['expires_at' => CarbonImmutable::now()->subMinute()]);

    expect($broker->validate($expiredToken, $fixture->orgA->id))->toBeNull();

    $anotherToken = inTenant($fixture->orgA, static fn () => $broker->createToken($userA, OtpChannel::Email));
    $userA->forceFill(['password' => Hash::make('ChangedAgain123!')])->save();
    $broker->invalidateForUser($userA);

    expect($broker->validate($anotherToken, $fixture->orgA->id))->toBeNull();

    $this->get("http://{$hostB}/password/reset/{$token}")
        ->assertRedirect(route('auth.password.request.show'));
});
