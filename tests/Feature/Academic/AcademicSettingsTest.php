<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;
use Modules\Settings\Enums\SettingType;
use Modules\Settings\Support\SettingRegistry;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);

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
