<?php

declare(strict_types=1);

use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Actions\ChangeOrganizationSlug;
use Modules\Platform\Actions\ChangeTenantState;
use Modules\Platform\Models\OrganizationDomain;
use Tests\Support\TwoTenantFixture;

it('keeps a suspended tenant read-only and refuses an archived tenant sign-in', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    app(ChangeTenantState::class)->execute($fixture->orgA, OrganizationStatus::Suspended, 'Fees unpaid for this term.');

    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->actingAs($owner)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->put("http://{$host}/app/organization/profile", [
            'legal_name' => 'Changed',
            'display_name' => 'Changed',
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
            'default_locale' => 'en',
            'fiscal_year_start_month' => 7,
        ])
        ->assertStatus(423);

    app(ChangeTenantState::class)->execute($fixture->orgA->fresh(), OrganizationStatus::Archived, 'The school closed permanently.');

    $this->post("http://{$host}/login", [
        'identifier' => $owner->email,
        'password' => 'Password123!',
    ])->assertNotFound();
});

it('keeps the previous address as a ninety day redirect when the slug changes', function (): void {
    $fixture = TwoTenantFixture::create();
    $oldDomain = $fixture->tenantA['domain']->domain;

    app(ChangeOrganizationSlug::class)->execute($fixture->orgA, 'alpha-new', 'The school asked for a shorter address.');

    $redirect = OrganizationDomain::query()->where('domain', $oldDomain)->firstOrFail();
    expect($redirect->is_primary)->toBeFalse();
    expect($redirect->redirect_until)->not->toBeNull();
    expect($redirect->redirect_until->greaterThan(now()->addDays(89)))->toBeTrue();
    expect($redirect->redirect_until->lessThan(now()->addDays(91)))->toBeTrue();
    expect(Organization::query()->find($fixture->orgA->id)?->slug)->toBe('alpha-new');
});
