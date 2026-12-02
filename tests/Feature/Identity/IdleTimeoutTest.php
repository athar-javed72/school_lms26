<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Enums\ScopeType;
use Modules\Identity\Http\Middleware\IdleTimeout;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('logs out after idle and absolute session limits', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);

    $idleMinutes = (int) config('security.session.idle_minutes.staff', 30);
    $absoluteHours = (int) config('security.session.absolute_hours.staff', 12);

    $started = CarbonImmutable::parse('2026-06-01T08:00:00+05:00');
    CarbonImmutable::setTestNow($started);

    $this->withSession([
        IdleTimeout::SESSION_AUTHENTICATED_AT => $started->toIso8601String(),
        IdleTimeout::SESSION_LAST_ACTIVITY_AT => $started->toIso8601String(),
    ]);

    CarbonImmutable::setTestNow($started->addMinutes($idleMinutes));
    $this->actingAs($authUser->fresh())
        ->get("http://{$host}/app/identity/profile")
        ->assertRedirect(route('auth.login'));

    auth()->logout();
    CarbonImmutable::setTestNow($started);

    $this->withSession([
        IdleTimeout::SESSION_AUTHENTICATED_AT => $started->toIso8601String(),
        IdleTimeout::SESSION_LAST_ACTIVITY_AT => $started->toIso8601String(),
    ]);

    CarbonImmutable::setTestNow($started->addHours($absoluteHours));
    $this->actingAs($authUser->fresh())
        ->get("http://{$host}/app/identity/profile")
        ->assertRedirect(route('auth.login'));

    CarbonImmutable::setTestNow();
});

it('regenerates the session on login and branch switch', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch2'];

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'session@alpha.darsora.test',
    ]);
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    inTenant($fixture->orgA, static function () use ($user, $fixture): void {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $fixture->tenantA['branch1']->id,
            'starts_on' => now()->toDateString(),
            'assigned_by' => $user->id,
            'reason' => 'Session test',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    });

    $this->get("http://{$host}/login");
    $guestSessionId = session()->getId();

    postLogin($this, $host, (string) $user->email);
    $loginSessionId = session()->getId();

    expect($loginSessionId)->not->toBe($guestSessionId);

    $beforeSwitch = session()->getId();

    $this->post("http://{$host}/app/identity/context/switch", [
        'active_branch_uuid' => $branch->uuid,
    ])->assertRedirect();

    expect(session()->getId())->not->toBe($beforeSwitch);
});
