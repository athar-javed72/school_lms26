<?php

declare(strict_types=1);

use Modules\Audit\Models\LoginEvent;
use Modules\Core\Enums\LoginEventType;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('logs out a tenant user on another organization host and records tenant_mismatch', function (): void {
    $fixture = TwoTenantFixture::create();
    $hostA = $fixture->tenantA['domain']->domain;
    $hostB = $fixture->tenantB['domain']->domain;

    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);

    $this->actingAs($authUser)
        ->get("http://{$hostA}/app/identity/profile")
        ->assertOk();

    $this->actingAs($authUser->fresh())
        ->get("http://{$hostB}/app/identity/profile")
        ->assertRedirect(route('auth.login'))
        ->assertSessionHasErrors(['identifier' => __('identity::auth.tenant_mismatch')]);

    expect(auth()->check())->toBeFalse();

    $event = LoginEvent::query()
        ->where('event', LoginEventType::TenantMismatch->value)
        ->where('user_id', $user->id)
        ->where('organization_id', $fixture->orgB->id)
        ->first();

    expect($event)->not->toBeNull();
});

it('uses a host-only session cookie domain', function (): void {
    expect(config('session.domain'))->toBeNull();
});
