<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

it('returns 403 for the Horizon dashboard in non-local environments', function (): void {
    expect(app()->environment())->toBe('testing');

    $this->get('/horizon')->assertForbidden();
    $this->getJson('/horizon/api/stats')->assertForbidden();

    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        $this->get('/horizon')->assertForbidden();
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

it('allows the Horizon gate only for a platform super admin', function (): void {
    $superAdmin = platformCoverageAdmin();

    $support = Tenancy::bypass(static function (): User {
        $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_support')->firstOrFail();
        $user = User::factory()->platformUser()->create();
        PlatformUserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $user->id,
            'reason' => 'Horizon gate',
            'created_at' => now(),
        ]);

        return $user;
    }, 'horizon support user');

    expect(Gate::forUser($superAdmin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($support)->allows('viewHorizon'))->toBeFalse();
});
