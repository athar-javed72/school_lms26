<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('supports platformUser, inOrganization, locked, and inactive factory states and user morph alias', function (): void {
    $fixture = TwoTenantFixture::create();

    $platformUser = User::factory()->platformUser()->create([
        'password' => 'PlatformSecret123!',
    ]);
    $tenantUser = User::factory()->inOrganization($fixture->orgA)->create([
        'password' => 'TenantSecret123!',
    ]);
    $lockedUser = User::factory()->inOrganization($fixture->orgA)->locked()->create();
    $inactiveUser = User::factory()->inOrganization($fixture->orgA)->inactive()->create();

    expect($platformUser->isPlatformUser())->toBeTrue()
        ->and($platformUser->organization_id)->toBeNull()
        ->and($platformUser->getMorphClass())->toBe('user')
        ->and($tenantUser->isPlatformUser())->toBeFalse()
        ->and($tenantUser->organization_id)->toBe($fixture->orgA->id)
        ->and(Hash::check('TenantSecret123!', $tenantUser->password))->toBeTrue()
        ->and($lockedUser->status)->toBe(UserStatus::Locked)
        ->and($lockedUser->locked_until)->not->toBeNull()
        ->and($inactiveUser->status)->toBe(UserStatus::Inactive)
        ->and($inactiveUser->deactivated_at)->not->toBeNull();
});

it('scopes tenant queries to the active organization and excludes platform users on tenant hosts', function (): void {
    $fixture = TwoTenantFixture::create();

    $platformUser = User::factory()->platformUser()->create();
    $userA = User::factory()->inOrganization($fixture->orgA)->create();
    $userB = User::factory()->inOrganization($fixture->orgB)->create();

    inTenant($fixture->orgA, static function () use ($platformUser, $userA, $userB): void {
        $ids = User::query()->pluck('id')->all();

        expect($ids)->toContain($userA->id)
            ->not->toContain($userB->id)
            ->not->toContain($platformUser->id);
    });

    // Without tenant context (platform host), UserScope returns only platform users.
    Tenancy::forget();
    $platformIds = User::query()->pluck('id')->all();
    expect($platformIds)->toContain($platformUser->id)
        ->not->toContain($userA->id)
        ->not->toContain($userB->id);

    // Explicit Tenancy::bypass() allows reading across tenants and platform.
    $allIds = Tenancy::bypass(static fn (): array => User::query()->pluck('id')->all(), 'Platform cross-tenant directory check');
    expect($allIds)->toContain($platformUser->id, $userA->id, $userB->id);
});

it('enforces organization-scoped uniqueness on email, mobile_e164, and username while allowing cross-org reuse', function (): void {
    $fixture = TwoTenantFixture::create();

    User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'shared@school.edu.pk',
        'mobile_e164' => '+923001112233',
        'username' => 'principal',
    ]);

    // Same identifiers in orgB are allowed.
    $userB = User::factory()->inOrganization($fixture->orgB)->create([
        'email' => 'shared@school.edu.pk',
        'mobile_e164' => '+923001112233',
        'username' => 'principal',
    ]);
    expect($userB->id)->toBeInt();

    // Duplicate email within orgA fails.
    expect(static fn (): User => User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'shared@school.edu.pk',
    ]))->toThrow(QueryException::class);

    // Duplicate email among platform users (organization_key = 0) fails.
    User::factory()->platformUser()->create(['email' => 'ops@darsora.test']);
    expect(static fn (): User => User::factory()->platformUser()->create([
        'email' => 'ops@darsora.test',
    ]))->toThrow(QueryException::class);
});

it('prevents mutating organization_id on existing users', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    expect(static function () use ($user, $fixture): void {
        Tenancy::bypass(static function () use ($user, $fixture): void {
            $user->forceFill(['organization_id' => $fixture->orgB->id])->save();
        }, 'Testing immutability');
    })->toThrow(DomainRuleViolation::class);
});

it('persists sessions in the database sessions table with organization_id index', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    config(['session.driver' => 'database']);
    $sessionManager = app('session');
    $driver = $sessionManager->driver('database');

    $sessionId = Str::random(40);
    $driver->setId($sessionId);
    $driver->start();
    $driver->put('active_branch_id', $fixture->tenantA['branch1']->id);
    $driver->save();
    $sessionId = $driver->getId();

    DB::table('sessions')
        ->where('id', $sessionId)
        ->update([
            'organization_id' => $fixture->orgA->id,
            'user_id' => $user->id,
        ]);

    $row = DB::table('sessions')->where('id', $sessionId)->first();

    expect($row)->not->toBeNull()
        ->and((int) $row->organization_id)->toBe($fixture->orgA->id)
        ->and((int) $row->user_id)->toBe($user->id)
        ->and($driver->getHandler()->read($sessionId))->not->toBe('');
});
