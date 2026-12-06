<?php

declare(strict_types=1);

use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\PlatformAnnouncement;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    $this->seed(PlanSeeder::class);
    ensureIdentityPermissionsSynced();
});

function platformHttpHost(): string
{
    return (string) config('darsora.hosts.platform');
}

it('browses organizations and opens the detail screen with search filters', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = platformHttpHost();
    $admin = platformSuperAdmin();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/organizations")
        ->assertOk()
        ->assertSee($fixture->orgA->display_name, false);

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/organizations?search={$fixture->orgA->slug}")
        ->assertOk()
        ->assertSee($fixture->orgA->display_name, false);

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/organizations/{$fixture->orgA->uuid}")
        ->assertOk()
        ->assertSee($fixture->orgA->display_name)
        ->assertSee($fixture->orgA->slug);
});

it('edits and updates a plan from the platform console', function (): void {
    $host = platformHttpHost();
    $admin = platformSuperAdmin();
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/plans")
        ->assertOk()
        ->assertSee($plan->name, false);

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/plans/{$plan->id}/edit")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->put("http://{$host}/platform/platform/plans/{$plan->id}", [
            'name' => 'Essential Revised',
            'description' => 'Revised limits for small schools',
            'max_active_students' => 400,
            'max_branches' => 2,
            'storage_gb' => 15,
            'sms_credits_monthly' => 500,
            'is_public' => 1,
            'is_active' => 1,
            'modules' => ['core', 'identity', 'organization'],
        ])
        ->assertRedirect();

    assertAudited('platform.plan.updated');

    expect($plan->fresh()->name)->toBe('Essential Revised')
        ->and($plan->fresh()->max_active_students)->toBe(400);
});

it('walks the organization provisioning wizard and checks slug availability', function (): void {
    $host = platformHttpHost();
    $admin = platformSuperAdmin();
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/organizations/create")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/organizations/slug?slug=fresh-academy-test")
        ->assertOk()
        ->assertJsonPath('available', true);

    $session = ['auth.two_factor_confirmed' => true];

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession($session)
        ->actingAs($admin)
        ->post("http://{$host}/platform/platform/organizations/draft", [
            'step' => 'organization',
            'legal_name' => 'Fresh Academy',
            'display_name' => 'Fresh Academy',
            'status' => 'trial',
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
            'default_locale' => 'en',
            'fiscal_year_start_month' => 7,
        ])
        ->assertRedirect();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession($session)
        ->actingAs($admin)
        ->post("http://{$host}/platform/platform/organizations/draft", [
            'step' => 'owner',
            'owner_name' => 'Sana Malik',
            'owner_email' => 'sana@fresh-academy.test',
            'owner_locale' => 'en',
        ])
        ->assertRedirect();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession($session)
        ->actingAs($admin)
        ->post("http://{$host}/platform/platform/organizations/draft", [
            'step' => 'slug',
            'slug' => 'fresh-academy-test',
        ])
        ->assertRedirect();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession($session)
        ->actingAs($admin)
        ->post("http://{$host}/platform/platform/organizations/draft", [
            'step' => 'plan',
            'plan_id' => $plan->id,
        ])
        ->assertRedirect();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession($session)
        ->actingAs($admin)
        ->post("http://{$host}/platform/platform/organizations/draft", [
            'step' => 'modules',
            'modules' => ['organization'],
        ])
        ->assertRedirect();
});

it('publishes a platform announcement from the announcements screen', function (): void {
    $host = platformHttpHost();
    $admin = platformSuperAdmin();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$host}/platform/platform/announcements")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->post("http://{$host}/platform/platform/announcements", [
            'title' => 'Scheduled maintenance window',
            'body' => 'Platform maintenance is planned for Sunday evening.',
            'audience' => 'all',
            'publish' => true,
        ])
        ->assertRedirect();

    $announcement = PlatformAnnouncement::query()->where('title', 'Scheduled maintenance window')->firstOrFail();

    assertAudited('platform.announcement.created');
    expect($announcement->published_at)->not->toBeNull();
});
