<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Middleware\ReadOnlyTenant;
use Modules\Core\Tenancy\TenantContext;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\DomainType;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Services\DomainTenantResolver;

beforeEach(function (): void {
    Route::middleware('tenant.web')->group(function (): void {
        Route::get('/_test/tenant/context', static function () {
            $context = app(TenantContext::class);

            return response()->json([
                'organization_id' => $context->organizationId,
                'organization_uuid' => $context->organizationUuid,
                'read_only' => $context->isReadOnly(),
                'locale' => $context->locale,
                'timezone' => $context->timezone,
            ]);
        });

        Route::post('/_test/tenant/write', static fn () => response()->json(['written' => true]))
            ->middleware(ReadOnlyTenant::class);
    });
});

it('resolves {slug}.darsora.test to the organization and populates TenantContext', function (): void {
    $organization = Organization::factory()->create([
        'slug' => 'cityschool',
        'timezone' => 'Asia/Karachi',
        'default_locale' => 'ur',
    ]);

    OrganizationDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain' => 'cityschool.darsora.test',
        'type' => DomainType::PlatformSubdomain,
        'is_primary' => true,
    ]);

    $this->get('http://cityschool.darsora.test/_test/tenant/context')
        ->assertOk()
        ->assertJson([
            'organization_id' => $organization->id,
            'organization_uuid' => $organization->uuid,
            'read_only' => false,
            'locale' => 'ur',
            'timezone' => 'Asia/Karachi',
        ]);
});

it('returns 404 for unknown hosts, non-tenant hosts, and reserved slugs', function (): void {
    $this->get('http://unknown-school.darsora.test/_test/tenant/context')->assertNotFound();
    $this->get('http://darsora.test/_test/tenant/context')->assertNotFound();
    $this->get('http://platform.darsora.test/_test/tenant/context')->assertNotFound();
    $this->get('http://hooks.darsora.test/_test/tenant/context')->assertNotFound();
    $this->get('http://adms.darsora.test/_test/tenant/context')->assertNotFound();
    $this->get('http://api.darsora.test/_test/tenant/context')->assertNotFound();

    // Even if a domain row somehow existed for a reserved slug, ResolveTenant rejects it with 404.
    $organization = Organization::factory()->create(['slug' => 'www-bypass']);
    OrganizationDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain' => 'www.darsora.test',
    ]);

    $this->get('http://www.darsora.test/_test/tenant/context')->assertNotFound();
    $this->getJson('http://www.darsora.test/_test/tenant/context')
        ->assertNotFound()
        ->assertJsonPath('code', 'core.not_found');
});

it('returns 404 for archived organizations and unverified custom domains', function (): void {
    $archived = Organization::factory()->archived()->create(['slug' => 'old-school']);
    OrganizationDomain::factory()->create([
        'organization_id' => $archived->id,
        'domain' => 'old-school.darsora.test',
    ]);

    $this->get('http://old-school.darsora.test/_test/tenant/context')->assertNotFound();

    $active = Organization::factory()->create(['slug' => 'cambridge-academy']);
    $custom = OrganizationDomain::factory()->custom(verified: false)->create([
        'organization_id' => $active->id,
        'domain' => 'portal.cambridge.edu.pk',
    ]);

    $this->get('http://portal.cambridge.edu.pk/_test/tenant/context')->assertNotFound();

    $custom->verified_at = now();
    $custom->save();

    $this->get('http://portal.cambridge.edu.pk/_test/tenant/context')
        ->assertOk()
        ->assertJsonPath('organization_id', $active->id);
});

it('sets read-only context for suspended organizations and blocks writes with 423 core.tenant_suspended', function (): void {
    $suspended = Organization::factory()->suspended()->create(['slug' => 'frozen-school']);
    OrganizationDomain::factory()->create([
        'organization_id' => $suspended->id,
        'domain' => 'frozen-school.darsora.test',
    ]);

    $this->get('http://frozen-school.darsora.test/_test/tenant/context')
        ->assertOk()
        ->assertJsonPath('read_only', true);

    $this->postJson('http://frozen-school.darsora.test/_test/tenant/write')
        ->assertStatus(423)
        ->assertJsonPath('code', 'core.tenant_suspended');

    $this->withSession(['_token' => 'test-token'])
        ->post('http://frozen-school.darsora.test/_test/tenant/write', ['_token' => 'test-token'])
        ->assertStatus(423);
});

it('returns 301 redirect to primary domain within redirect_until window and 404 after expiry', function (): void {
    Carbon::setTestNow('2026-12-02 10:00:00');

    try {
        $organization = Organization::factory()->create(['slug' => 'new-city']);

        OrganizationDomain::factory()->create([
            'organization_id' => $organization->id,
            'domain' => 'new-city.darsora.test',
            'is_primary' => true,
        ]);

        OrganizationDomain::factory()->create([
            'organization_id' => $organization->id,
            'domain' => 'old-city.darsora.test',
            'is_primary' => false,
            'redirect_until' => now()->addDays(90),
        ]);

        $this->get('http://old-city.darsora.test/_test/tenant/context?tab=fees')
            ->assertStatus(301)
            ->assertRedirect('http://new-city.darsora.test/_test/tenant/context?tab=fees');

        Carbon::setTestNow('2027-04-01 00:00:00');

        $this->get('http://old-city.darsora.test/_test/tenant/context?tab=fees')
            ->assertNotFound();
    } finally {
        Carbon::setTestNow();
    }
});

it('caches tenant resolution at host:{host}:v{n} and invalidates on domain or organization changes', function (): void {
    $organization = Organization::factory()->create(['slug' => 'cached-school']);
    $domain = OrganizationDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain' => 'cached-school.darsora.test',
        'is_primary' => true,
    ]);

    /** @var DomainTenantResolver $resolver */
    $resolver = app(DomainTenantResolver::class);

    $firstKey = $resolver->currentCacheKey('cached-school.darsora.test');
    expect($firstKey)->toMatch('/^host:cached-school\.darsora\.test:v\d+$/');

    $resolved = $resolver->resolveByHost('cached-school.darsora.test');
    expect($resolved)->not->toBeNull()
        ->and($resolved?->isSuspended())->toBeFalse()
        ->and(Cache::has($firstKey))->toBeTrue();

    // Updating organization status invalidates cache
    $organization->status = OrganizationStatus::Suspended;
    $organization->save();

    $secondKey = $resolver->currentCacheKey('cached-school.darsora.test');
    expect($secondKey)->not->toBe($firstKey)
        ->and($resolver->resolveByHost('cached-school.darsora.test')?->isSuspended())->toBeTrue();

    // Updating domain invalidates cache
    $domain->is_primary = false;
    $domain->save();

    $thirdKey = $resolver->currentCacheKey('cached-school.darsora.test');
    expect($thirdKey)->not->toBe($secondKey);
});
