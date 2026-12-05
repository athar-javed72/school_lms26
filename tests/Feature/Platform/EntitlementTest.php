<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Identity\Models\User;
use Modules\Platform\Actions\OverrideModuleEntitlement;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;
use Modules\Platform\Services\EntitlementService;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Route::middleware(['portal.app', 'module:hr'])->get('/app/hr/entitlement-probe', static fn () => 'ok')->name('app.hr.entitlement_probe');
});

it('returns 404 for a disabled standard module and hides its navigation', function (): void {
    $this->seed(PlanSeeder::class);
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();

    OrganizationSubscription::query()->create([
        'organization_id' => $fixture->orgA->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_on' => now()->toDateString(),
    ]);

    $registry = app(NavigationRegistry::class);
    $registry->add(new NavigationItem('app', 'settings', 'platform::screens.health.title', 'app.hr.entitlement_probe', null, 'hr', 900, 'clock'));

    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->actingAs($owner)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/app/hr/entitlement-probe")
        ->assertNotFound();

    $this->actingAs($owner)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/app/organization/profile")
        ->assertOk()
        ->assertDontSee(__('platform::screens.health.title'), false);
});

it('lets an override lapse and refuses a module whose dependency is disabled', function (): void {
    $fixture = TwoTenantFixture::create();
    $service = app(EntitlementService::class);
    $actor = User::factory()->platformUser()->create();

    app(OverrideModuleEntitlement::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        actorId: (int) $actor->id,
        moduleKey: 'hr',
        isEnabled: true,
        endsOn: now()->subDay()->toDateString(),
        reason: 'Temporary access that already ended.',
    );

    expect($service->isEnabled((int) $fixture->orgA->id, 'hr'))->toBeFalse();

    app(OverrideModuleEntitlement::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        actorId: (int) $actor->id,
        moduleKey: 'timetable',
        isEnabled: true,
        endsOn: null,
        reason: 'Enable timetable without its staff dependency.',
    );

    expect($service->isEnabled((int) $fixture->orgA->id, 'timetable'))->toBeFalse();

    app(OverrideModuleEntitlement::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        actorId: (int) $actor->id,
        moduleKey: 'hr',
        isEnabled: true,
        endsOn: null,
        reason: 'Staff module is required by the timetable.',
    );
    app(OverrideModuleEntitlement::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        actorId: (int) $actor->id,
        moduleKey: 'administration',
        isEnabled: true,
        endsOn: null,
        reason: 'Administration is required by the timetable.',
    );

    expect($service->isEnabled((int) $fixture->orgA->id, 'hr'))->toBeTrue();
    expect($service->isEnabled((int) $fixture->orgA->id, 'administration'))->toBeTrue();
    expect($service->isEnabled((int) $fixture->orgA->id, 'timetable'))->toBeTrue();
});
