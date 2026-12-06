<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Settings\Actions\SaveBranding;
use Modules\Settings\Actions\SaveTerminologyOverride;
use Modules\Settings\Actions\UpdateSetting;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Models\TranslationOverride;
use Tests\Support\TwoTenantFixture;

it('saves and resets terminology overrides with audit entries', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($owner): void {
        app(SaveTerminologyOverride::class)->execute(
            locale: 'en',
            key: 'organization.terms.branch',
            value: 'Campus',
            userId: (int) $owner->id,
            reason: 'Prefer campus wording for parents',
        );

        $row = TranslationOverride::query()
            ->where('translation_key', 'organization.terms.branch')
            ->where('locale', 'en')
            ->first();

        expect($row)->not->toBeNull()
            ->and($row?->value)->toBe('Campus');

        assertAudited('settings.terminology.updated', $row, 'Prefer campus wording for parents');

        app(SaveTerminologyOverride::class)->execute(
            locale: 'en',
            key: 'organization.terms.branch',
            value: 'Site',
            userId: (int) $owner->id,
        );

        app(SaveTerminologyOverride::class)->reset('en', 'organization.terms.branch', (int) $owner->id);

        expect(TranslationOverride::query()
            ->where('translation_key', 'organization.terms.branch')
            ->where('locale', 'en')
            ->exists())->toBeFalse();

        assertAudited('settings.terminology.reset');

        // Resetting a missing key is a no-op.
        app(SaveTerminologyOverride::class)->reset('en', 'organization.terms.branch', (int) $owner->id);
    });
});

it('updates organization settings and saves branding color without a logo', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($fixture, $owner): void {
        app(UpdateSetting::class)->execute(
            'localization.default_locale',
            SettingScope::Organization,
            (int) $fixture->orgA->id,
            'ur',
            'Switch default language to Urdu for staff',
            (int) $owner->id,
        );

        assertAudited('settings.setting.updated');

        $scale = app(SaveBranding::class)->execute(
            color: '#088178',
            logo: null,
            reason: 'Align brand color with the school crest',
            userId: (int) $owner->id,
            organizationId: (int) $fixture->orgA->id,
        );

        expect($scale->brand)->not->toBe('')
            ->and($scale->steps)->not->toBeEmpty();
    });
});

it('resets organization settings and refuses invalid scope changes', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $branchId = (int) $fixture->tenantA['branch1']->id;

    inTenant($fixture->orgA, static function () use ($fixture, $owner, $branchId): void {
        app(UpdateSetting::class)->execute(
            'localization.currency_label',
            SettingScope::Organization,
            (int) $fixture->orgA->id,
            'PKR',
            'Set currency label for receipts',
            (int) $owner->id,
        );

        app(UpdateSetting::class)->reset(
            'localization.currency_label',
            SettingScope::Organization,
            (int) $fixture->orgA->id,
            'Revert to inherited label',
            (int) $owner->id,
        );

        assertAudited('settings.setting.reset');

        expect(static fn () => app(UpdateSetting::class)->execute(
            'localization.default_locale',
            SettingScope::Branch,
            $branchId,
            'ur',
            null,
            (int) $owner->id,
        ))->toThrow(DomainRuleViolation::class);
    });
});

it('stores branding logo variants when an image is uploaded', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($fixture, $owner): void {
        $logo = UploadedFile::fake()->image('crest.png', 200, 80);

        $scale = app(SaveBranding::class)->execute(
            color: '#283E5D',
            logo: $logo,
            reason: 'Upload crest for navigation and PDFs',
            userId: (int) $owner->id,
            organizationId: (int) $fixture->orgA->id,
        );

        expect($scale->brand)->not->toBe('');
    });
});
