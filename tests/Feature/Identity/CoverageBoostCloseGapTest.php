<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Adapters\LogOtpDelivery;
use Modules\Identity\Contracts\UserPreferenceStore;
use Modules\Identity\Database\Factories\TrustedDeviceFactory;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Services\Fortify\FortifyLoginResponse;
use Modules\Identity\Services\HomeRedirector;
use Modules\Identity\Services\UserLookupByDestination;
use Modules\Identity\Support\PermissionRegistry;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('covers app profile show and update including urdu font preference', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    test()->get("http://{$host}/app/identity/profile")->assertOk();

    test()->put("http://{$host}/app/identity/profile", [
        'name' => 'Coverage Owner',
        'name_ur' => 'مالک',
        'locale' => 'ur',
        'urdu_font' => 'naskh',
    ])->assertRedirect();

    expect(session('preferred_urdu_font'))->toBe('naskh')
        ->and(auth()->user()?->fresh()?->locale)->toBe('ur')
        ->and(auth()->user()?->fresh()?->name)->toBe('Coverage Owner');
});

it('covers preference store get and put defaults', function (): void {
    $user = User::factory()->platformUser()->create(['preferences' => null]);
    /** @var UserPreferenceStore $store */
    $store = app(UserPreferenceStore::class);

    expect($store->get($user, 'theme', 'light'))->toBe('light');

    $store->put($user, 'theme', 'dark');
    expect($store->get($user->fresh(), 'theme'))->toBe('dark')
        ->and($store->get($user->fresh(), 'missing', 'x'))->toBe('x');
});

it('covers Fortify login response json and redirect forms', function (): void {
    $response = app(FortifyLoginResponse::class);

    $web = Request::create('/login', 'POST');
    $webResponse = $response->toResponse($web);
    expect($webResponse->isRedirect())->toBeTrue();

    $json = Request::create('/login', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $jsonResponse = $response->toResponse($json);
    expect($jsonResponse->headers->get('content-type'))->toContain('json')
        ->and($jsonResponse->getData(true)['two_factor'])->toBeFalse()
        ->and($jsonResponse->getData(true)['redirect'])->toBe(app(HomeRedirector::class)->url());
});

it('covers permission registry validation and lookups', function (): void {
    $registry = new PermissionRegistry;
    $valid = [
        'key' => 'identity.probe.view',
        'module' => 'identity',
        'resource' => 'probe',
        'action' => 'view',
        'label_en' => 'Probe',
        'label_ur' => 'جانچ',
        'is_sensitive' => false,
        'allowed_scope_types' => ['organization'],
        'portal' => 'app',
        'release' => 'R1',
        'org_scope_only' => false,
        'default_template_roles' => [],
    ];
    $registry->register($valid);

    expect($registry->get('identity.probe.view')['key'])->toBe('identity.probe.view')
        ->and($registry->keys())->toContain('identity.probe.view')
        ->and($registry->all())->not->toBeEmpty()
        ->and($registry->get('missing'))->toBeNull();

    $missingModule = $valid;
    unset($missingModule['module']);
    expect(static fn () => $registry->register($missingModule))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => $registry->register([...$valid, 'key' => 'BadKey']))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => $registry->register([...$valid, 'module' => 'other']))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => $registry->register([
            ...$valid,
            'key' => 'identity.probe.explode',
            'action' => 'explode',
        ]))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => $registry->register([...$valid, 'portal' => 'not-a-portal']))->toThrow(InvalidArgumentException::class);
});

it('covers user lookup by email username and mobile across hosts', function (): void {
    $fixture = TwoTenantFixture::create();
    /** @var UserLookupByDestination $lookup */
    $lookup = app(UserLookupByDestination::class);

    expect($lookup->find('   ', false))->toBeNull()
        ->and($lookup->find('nobody@example.test', false))->toBeNull();

    $platform = User::factory()->platformUser()->create([
        'email' => 'platform-lookup@example.test',
        'username' => 'plat_lookup',
        'mobile_e164' => '+923001112233',
    ]);

    expect($lookup->find('platform-lookup@example.test', true)?->is($platform))->toBeTrue()
        ->and($lookup->find('plat_lookup', true)?->is($platform))->toBeTrue()
        ->and($lookup->find('+923001112233', true)?->is($platform))->toBeTrue();

    $tenantUser = null;
    inTenant($fixture->orgA, function () use ($fixture, &$tenantUser): void {
        $tenantUser = User::factory()->create([
            'organization_id' => $fixture->orgA->id,
            'email' => 'tenant-lookup@example.test',
            'username' => 'tenant_lookup',
            'mobile_e164' => '+923009998877',
        ]);
    });

    Tenancy::forget();
    expect($lookup->find('tenant-lookup@example.test', false))->toBeNull();

    Tenancy::actAs($fixture->orgA);
    expect($lookup->find('tenant-lookup@example.test', false)?->is($tenantUser))->toBeTrue()
        ->and($lookup->find('tenant_lookup', false)?->is($tenantUser))->toBeTrue()
        ->and($lookup->find('+923009998877', false)?->is($tenantUser))->toBeTrue();
    Tenancy::forget();
});

it('covers trusted device factory states and log otp delivery password/activation paths', function (): void {
    $fixture = TwoTenantFixture::create();

    inTenant($fixture->orgA, function () use ($fixture): void {
        $user = User::factory()->create(['organization_id' => $fixture->orgA->id]);
        $device = TrustedDeviceFactory::new()->forUser($user)->revoked($user->id)->create();
        expect($device->user_id)->toBe($user->id)
            ->and($device->organization_id)->toBe($fixture->orgA->id)
            ->and($device->revoked_at)->not->toBeNull();

        $logger = app(LogOtpDelivery::class);
        $logger->send('activation@example.test', '123456', OtpPurpose::Activation, OtpChannel::Email, $user);
        $logger->send('pw@example.test', '654321', OtpPurpose::PasswordChanged, OtpChannel::Email, $user);
    });
});
