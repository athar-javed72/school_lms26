<?php

declare(strict_types=1);

use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('rejects the next request after the user is deactivated', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);

    $this->actingAs($authUser)
        ->get("http://{$host}/app/identity/profile")
        ->assertOk();

    inTenant($fixture->orgA, static function () use ($authUser): void {
        $authUser->forceFill([
            'status' => UserStatus::Inactive,
            'deactivated_at' => now(),
        ])->save();
    });

    $this->actingAs($authUser->fresh())
        ->get("http://{$host}/app/identity/profile")
        ->assertRedirect(route('auth.login'));

    expect(auth()->check())->toBeFalse();
});
