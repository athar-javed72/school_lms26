<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;
use Modules\Settings\Actions\UpdateSetting;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Enums\SettingType;
use Modules\Settings\Services\SettingResolver;
use Modules\Settings\Support\SettingRegistry;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

afterEach(function (): void {
    Carbon::setTestNow();
});

it('renders academic.session_defaults as a structured form with no raw JSON and validates updates', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $fixture->tenantA['branch1']);
    $auth = ['auth.two_factor_confirmed' => true];

    // Structured form renders in EN with zero raw JSON textarea
    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.settings.settings.edit', ['category' => 'academic'], false))
        ->assertOk()
        ->assertDontSee('<textarea', false)
        ->assertSee('School and college')
        ->assertSee('Cambridge')
        ->assertSee('Working days');

    // Unmanaged json setting without its own formView is never rendered or accepted
    app(SettingRegistry::class)->definition(
        key: 'academic.raw_json_probe',
        type: SettingType::Json,
        default: ['secret' => 'value'],
        scopes: ['organization'],
        tightenOnly: false,
        category: 'academic',
        labelKey: 'academic::settings.session_defaults',
        helpKey: 'academic::settings.session_defaults_help',
    );

    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.settings.settings.edit', ['category' => 'academic'], false))
        ->assertOk()
        ->assertDontSee('<textarea', false)
        ->assertDontSee('academic.raw_json_probe')
        ->assertDontSee('branding.accent_scale');

    // Invalid day for April (31) is rejected with translated error
    $invalid = SessionDefaultsResolver::defaultMatrix();
    $invalid['school']['start_month'] = 4;
    $invalid['school']['start_day'] = 31;

    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.settings.settings.update', ['category' => 'academic'], false), [
            'settings' => [
                'academic.session_defaults' => $invalid,
            ],
            'reason' => 'Testing invalid date rejection',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast', __('academic::errors.invalid_session_defaults_date', [
            'profile' => __('academic::settings.profiles.school'),
            'field' => __('academic::settings.dates.start'),
        ]));

    // Empty working days rejected
    $noDays = SessionDefaultsResolver::defaultMatrix();
    $noDays['cambridge']['working_days'] = [];

    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.settings.settings.update', ['category' => 'academic'], false), [
            'settings' => [
                'academic.session_defaults' => $noDays,
            ],
            'reason' => 'Testing empty working days rejection',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast', __('academic::errors.invalid_session_defaults_days', [
            'profile' => __('academic::settings.profiles.cambridge'),
        ]));

    // Valid matrix saves, audits, and drives SessionDefaultsResolver
    $updated = SessionDefaultsResolver::defaultMatrix();
    $updated['school']['start_month'] = 5;
    $updated['school']['start_day'] = 15;
    $updated['school']['working_days'] = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.settings.settings.update', ['category' => 'academic'], false), [
            'settings' => [
                'academic.session_defaults' => $updated,
            ],
            'reason' => 'Updating school session defaults for pilot',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast', __('settings::screens.saved'));

    inTenant($org, static function (): void {
        assertAudited('settings.setting.updated', null, 'Updating school session defaults for pilot');
        $school = Institution::factory()->create([
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::National,
        ]);
        $dates = app(SessionDefaultsResolver::class)->resolveDates($school, AcademicTrack::National, 2026);
        expect($dates['starts_on']->toDateString())->toBe('2026-05-15');
    });

    // Urdu renders translated labels cleanly with no raw keys
    $owner->forceFill(['locale' => 'ur'])->save();
    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.settings.settings.edit', ['category' => 'academic'], false))
        ->assertOk()
        ->assertDontSee('<textarea', false)
        ->assertDontSee('academic::')
        ->assertSee('اسکول اور کالج')
        ->assertSee('کیمبرج')
        ->assertSee('کام کے دن');
});

it('resolves academic.session_defaults for the requested institution rather than the active branch institution', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $instA = $fixture->tenantA['institution'];
    $branchA = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branchA);

    inTenant($org, static function () use ($instA, $branchA, $owner): void {
        Tenancy::current()->activeBranchId = (int) $branchA->id;

        $instA->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);
        $instB = Institution::factory()->create([
            'name' => 'Beta School',
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::National,
            'is_active' => true,
        ]);

        $overrideB = SessionDefaultsResolver::defaultMatrix();
        $overrideB['school']['start_month'] = 6;
        $overrideB['school']['start_day'] = 10;

        app(UpdateSetting::class)->execute(
            key: 'academic.session_defaults',
            scope: SettingScope::Institution,
            scopeId: (int) $instB->id,
            value: $overrideB,
            reason: 'Institution B custom start date',
            userId: (int) $owner->id,
        );

        $resolver = app(SessionDefaultsResolver::class);
        $datesA = $resolver->resolveDates($instA, AcademicTrack::National, 2026);
        $datesB = $resolver->resolveDates($instB, AcademicTrack::National, 2026);

        expect($datesA['starts_on']->toDateString())->toBe('2026-04-01')
            ->and($datesB['starts_on']->toDateString())->toBe('2026-06-10');
    });
});

it('suggests session start year from org timezone or after the latest compatible session', function (): void {
    Carbon::setTestNow(Carbon::create(2027, 1, 15, 10, 0, 0, 'Asia/Karachi'));

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $host = $fixture->tenantA['domain']->domain;
    $inst = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $branch);
    $auth = ['auth.two_factor_confirmed' => true];

    inTenant($org, static function () use ($inst): void {
        $inst->update(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);

        $resolver = app(SessionDefaultsResolver::class);
        expect($resolver->suggestStartYear($inst, AcademicTrack::National))->toBe(2026);
    });

    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.academic.sessions.create', ['institution' => $inst->uuid], false))
        ->assertOk()
        ->assertSee('value="2026-2027"', false);

    inTenant($org, static function () use ($inst): void {
        AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::National,
            'name' => '2026-2027',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Active,
        ]);

        $resolver = app(SessionDefaultsResolver::class);
        expect($resolver->suggestStartYear($inst, AcademicTrack::National))->toBe(2027);
    });

    test()->withSession($auth)->actingAs($owner)
        ->get("http://{$host}".route('app.academic.sessions.create', ['institution' => $inst->uuid], false))
        ->assertOk()
        ->assertSee('value="2027-2028"', false);
});

it('preserves dotted setting inputs after a refused save and stores string, number, and true boolean values', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($org);
    $owner = actingAsRole('org_owner', organization: $org, branch: $fixture->tenantA['branch1']);
    $auth = ['auth.two_factor_confirmed' => true];

    $registry = app(SettingRegistry::class);
    $registry->definition(
        key: 'academic.probe_label',
        type: SettingType::String,
        default: 'Default Label',
        scopes: ['organization'],
        tightenOnly: false,
        category: 'academic',
        labelKey: 'academic::settings.session_defaults',
        helpKey: 'academic::settings.session_defaults_help',
    );
    $registry->definition(
        key: 'academic.probe_limit',
        type: SettingType::Int,
        default: 10,
        scopes: ['organization'],
        tightenOnly: false,
        category: 'academic',
        labelKey: 'academic::settings.session_defaults',
        helpKey: 'academic::settings.session_defaults_help',
    );
    $registry->definition(
        key: 'academic.probe_flag',
        type: SettingType::Bool,
        default: false,
        scopes: ['organization'],
        tightenOnly: false,
        category: 'academic',
        labelKey: 'academic::settings.session_defaults',
        helpKey: 'academic::settings.session_defaults_help',
    );

    $invalidMatrix = SessionDefaultsResolver::defaultMatrix();
    $invalidMatrix['school']['start_month'] = 2;
    $invalidMatrix['school']['start_day'] = 30;

    $response = test()->withSession($auth)->actingAs($owner)
        ->followingRedirects()
        ->from("http://{$host}".route('app.settings.settings.edit', ['category' => 'academic'], false))
        ->put("http://{$host}".route('app.settings.settings.update', ['category' => 'academic'], false), [
            'settings' => [
                'academic.probe_label' => 'Kept After Refusal',
                'academic.probe_limit' => '42',
                'academic.probe_flag' => '1',
                'academic.session_defaults' => $invalidMatrix,
            ],
            'reason' => 'Testing refused save preserves old input',
        ])
        ->assertOk()
        ->assertSee('value="Kept After Refusal"', false)
        ->assertSee('value="42"', false);

    expect($response->getContent())->toMatch('/name="settings\[academic\.probe_flag\]"\s+value="1"\s+checked/')
        ->and($response->getContent())->toMatch('/id="sd-school-start-day"[\s\S]*?<option value="30"[^>]*selected/');

    $validMatrix = SessionDefaultsResolver::defaultMatrix();
    test()->withSession($auth)->actingAs($owner)
        ->put("http://{$host}".route('app.settings.settings.update', ['category' => 'academic'], false), [
            'settings' => [
                'academic.probe_label' => 'Saved Label',
                'academic.probe_limit' => '25',
                'academic.probe_flag' => '1',
                'academic.session_defaults' => $validMatrix,
            ],
            'reason' => 'Saving mixed scalar types cleanly',
        ])
        ->assertRedirect()
        ->assertSessionHas('toast', __('settings::screens.saved'));

    inTenant($org, static function (): void {
        $resolver = app(SettingResolver::class);
        expect($resolver->resolve('academic.probe_label')->value)->toBe('Saved Label')
            ->and($resolver->resolve('academic.probe_limit')->value)->toBe(25)
            ->and($resolver->resolve('academic.probe_flag')->value)->toBeTrue();
    });
});
