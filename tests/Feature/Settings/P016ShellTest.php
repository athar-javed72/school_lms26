<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Modules\Audit\Models\AuditLog;
use Modules\Audit\Services\AuditWriter;
use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry;
use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\PeriodLocked;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Support\OnboardingStepRegistry;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Models\Setting;
use Modules\Settings\Models\TranslationOverride;
use Modules\Settings\Services\SettingResolver;
use Tests\Support\TwoTenantFixture;

it('resolves settings from branch over institution over organization over the code default', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $institutionId = (int) $branch->institution_id;

    inTenant($fixture->orgA, function () use ($fixture, $branch, $institutionId): void {
        Setting::query()->create([
            'scope_type' => SettingScope::Organization,
            'scope_id' => $fixture->orgA->id,
            'setting_key' => 'security.idle_minutes_staff',
            'value' => 20,
        ]);
        Setting::query()->create([
            'scope_type' => SettingScope::Institution,
            'scope_id' => $institutionId,
            'setting_key' => 'security.idle_minutes_staff',
            'value' => 12,
        ]);
        Setting::query()->create([
            'scope_type' => SettingScope::Branch,
            'scope_id' => $branch->id,
            'setting_key' => 'security.idle_minutes_staff',
            'value' => 8,
        ]);

        $resolver = app(SettingResolver::class);
        $resolver->bumpVersion();

        expect($resolver->resolve('security.idle_minutes_staff', $branch->id, $institutionId)->value)->toBe(8)
            ->and($resolver->resolve('security.idle_minutes_staff', null, $institutionId)->value)->toBe(12)
            ->and($resolver->resolve('security.idle_minutes_staff')->value)->toBe(20)
            ->and($resolver->resolve('localization.default_locale')->value)->toBe('en');
    });
});

it('refuses to loosen a tighten-only setting at a lower level and bumps the cache version', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = $fixture->tenantA['domain']->domain;

    $version = inTenant($fixture->orgA, fn () => app(SettingResolver::class)->version());

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($user)
        ->put("http://{$host}/app/settings/settings/security?scope=branch", [
            'settings' => ['security.idle_minutes_staff' => 99],
            'reason' => 'Trying to loosen the idle limit',
        ])
        ->assertSessionHas('toast');

    inTenant($fixture->orgA, function () use ($version): void {
        expect(app(SettingResolver::class)->version())->toBeGreaterThanOrEqual($version);
        expect(Setting::query()->where('setting_key', 'security.idle_minutes_staff')->where('value', 99)->exists())->toBeFalse();
    });
});

it('shows a terminology override only inside that organization', function (): void {
    $fixture = TwoTenantFixture::create();
    $ownerA = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $ownerB = actingAsRole('org_owner', $fixture->orgB, $fixture->tenantB['branch1']);

    inTenant($fixture->orgA, function (): void {
        TranslationOverride::query()->create([
            'locale' => 'en',
            'translation_key' => 'terms.class',
            'value' => 'Grade',
        ]);
        Cache::forever('org:'.Tenancy::current()->requireOrganization().':i18n:version', 2);
    });

    $translator = app('translator');
    (new ReflectionProperty($translator, 'loaded'))->setValue($translator, []);
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($ownerA)
        ->get('http://'.$fixture->tenantA['domain']->domain.'/app/settings/terminology')
        ->assertOk()
        ->assertSee('Grade');

    (new ReflectionProperty($translator, 'loaded'))->setValue($translator, []);
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($ownerB)
        ->get('http://'.$fixture->tenantB['domain']->domain.'/app/settings/terminology')
        ->assertOk()
        ->assertSee('Class')
        ->assertDontSee('Grade');
});

it('keeps baseline navigation and hides an unentitled module item', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = actingAsRole('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
    app(NavigationRegistry::class)->add(new NavigationItem(
        portal: 'app',
        group: 'operations',
        labelKey: 'library::navigation.hidden_probe',
        route: 'app.home',
        permission: null,
        moduleKey: 'library',
        sortOrder: 900,
        icon: 'library',
    ));

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($user)
        ->get('http://'.$fixture->tenantA['domain']->domain.'/app')
        ->assertOk()
        ->assertSee(__('core::navigation.home'))
        ->assertSee(__('identity::navigation.profile'))
        ->assertDontSee('library::navigation.hidden_probe');
});

it('renders home and period lock icons with intact svg shapes', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $html = $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($user)
        ->get('http://'.$fixture->tenantA['domain']->domain.'/app')
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8')
        ->toContain('M7 11V7a5 5 0 0 1 10 0v4')
        ->toContain('width="18"')
        ->toContain('height="11"');
});

it('guards widget data and hides the onboarding checklist after completion', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = 'http://'.$fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $teacher = actingAsRole('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($teacher)
        ->get($host.'/app/reporting/widgets/organization.onboarding_checklist')
        ->assertForbidden();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get($host.'/app/reporting/widgets/organization.onboarding_checklist')
        ->assertOk()
        ->assertJsonPath('visible', true);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get($host.'/app')
        ->assertOk()
        ->assertSee(__('reporting::widgets.onboarding'))
        ->assertSee(__('ui.statuses.pending'))
        ->assertSee(route('app.organization.profile.show'), false);

    inTenant($fixture->orgA, function () use ($owner): void {
        $registry = app(OnboardingStepRegistry::class);
        foreach ($registry->steps() as $step) {
            $registry->complete($step['key'], (int) $owner->id);
        }
    });

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get($host.'/app')
        ->assertOk()
        ->assertDontSee(__('reporting::widgets.onboarding'));
});

it('masks audit values and refuses record history without the record view permission', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = 'http://'.$fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, function (): void {
        app(AuditWriter::class)->record(new AuditEntry(
            action: 'identity.user.updated',
            module: 'identity',
            auditableType: 'user',
            oldValues: ['cnic' => '3520112345671'],
            newValues: ['cnic' => '3520112345671'],
        ));
    });

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get($host.'/app/audit/logs?module=identity')
        ->assertOk()
        ->assertSee('***')
        ->assertDontSee('3520112345671');

    $branch = $fixture->tenantA['branch1']->uuid;
    $other = $fixture->tenantB['branch1']->uuid;
    $examiner = actingAsRole('exam_controller', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($examiner)
        ->get($host.'/app/audit/record-history/branch/'.$branch)
        ->assertForbidden();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get($host.'/app/audit/record-history/branch/'.$branch)
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get($host.'/app/audit/record-history/branch/'.$other)
        ->assertNotFound();
});

it('locks a period from the screen and then rejects writes in that period', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = actingAsRole('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($user)
        ->post($host.'/app/core/period-locks', [
            'module' => 'fee',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'reason' => 'Month is closed for fees',
        ])
        ->assertRedirect();

    assertAudited('core.period_lock.locked');

    inTenant($fixture->orgA, function () use ($fixture): void {
        expect(fn () => app(PeriodLockService::class)->assertOpen(
            'fee',
            $fixture->tenantA['branch1']->id,
            '2026-11-15',
        ))->toThrow(PeriodLocked::class);
    });
});

it('returns platform home for a platform administrator', function (): void {
    $admin = platformCoverageAdmin();
    $platformHost = (string) config('darsora.hosts.platform');

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin)
        ->get("http://{$platformHost}/platform")
        ->assertOk()
        ->assertSee(__('reporting::widgets.tenants_by_state'));
});

it('formats widget stamps without ISO 8601 timestamps in the body', function (): void {
    $admin = platformCoverageAdmin();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($admin);

    /** @var DashboardWidgetRegistry $registry */
    $registry = app(DashboardWidgetRegistry::class);
    $iso = '/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/';

    foreach ($registry->forPortal('platform') as $widget) {
        $payload = $widget->payload();
        $encoded = json_encode($payload['body'] ?? [], JSON_THROW_ON_ERROR);
        expect($encoded)->not->toMatch($iso);

        if (isset($payload['as_of']) && is_string($payload['as_of']) && $payload['as_of'] !== '') {
            expect($payload['as_of'])->not->toMatch($iso);
        }
    }

    $health = $registry->find('platform.system_health')?->payload();
    $healthBody = json_encode($health['body'] ?? [], JSON_THROW_ON_ERROR);
    expect($healthBody)->not->toContain(__('reporting::widgets.health_webhooks'));
});

it('records an audit entry when a setting changes', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = $fixture->tenantA['domain']->domain;

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($user)
        ->put("http://{$host}/app/settings/settings/security", [
            'settings' => ['security.idle_minutes_staff' => 10],
            'reason' => 'Shorter idle time for staff',
        ])
        ->assertRedirect();

    assertAudited('settings.setting.updated');
    expect(AuditLog::query()->where('action', 'settings.setting.updated')->exists())->toBeTrue();
});
