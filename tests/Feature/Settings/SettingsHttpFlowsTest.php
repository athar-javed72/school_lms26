<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Settings\Models\TranslationOverride;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('renders the language settings screen for organization owners', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/settings/language")
        ->assertOk();
});

it('saves a terminology override from the terminology screen', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->put("http://{$host}/app/settings/terminology", [
            'locale' => 'en',
            'translation_key' => 'terms.class',
            'value' => 'Grade',
            'reason' => 'Parents understand grade better than class',
        ])
        ->assertRedirect();

    inTenant($fixture->orgA, static function (): void {
        expect(TranslationOverride::query()
            ->where('locale', 'en')
            ->where('translation_key', 'terms.class')
            ->value('value'))->toBe('Grade');
    });

    assertAudited('settings.terminology.updated');
});

it('updates branding colour and optional logo from the branding screen', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/settings/branding")
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->put("http://{$host}/app/settings/branding", [
            'brand_color' => '#335577',
            'reason' => 'Match the updated school crest colours',
            'logo' => UploadedFile::fake()->image('crest.png', 180, 60),
        ])
        ->assertRedirect();

    inTenant($fixture->orgA, static function (): void {
        expect(app(SettingResolver::class)->get('branding.brand_color'))->toBe('#335577');
    });

    assertAudited('settings.setting.updated');
    expect(Cache::get('org:'.$fixture->orgA->id.':i18n:version'))->toBeNull();
});
