<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Contracts\OrganizationSettingsApplicator;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Notification\Notifications\TemplatedMail;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Actions\ProvisionOrganization;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Events\OrganizationProvisioned;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;

it('provisions an organization with a domain, subscription, role copies, and an owner invitation after commit', function (): void {
    $this->seed(PlanSeeder::class);
    Mail::fake();
    Event::fake([OrganizationProvisioned::class]);

    $actor = User::factory()->platformUser()->create();
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();

    $organization = app(ProvisionOrganization::class)->execute(
        actorId: (int) $actor->id,
        legalName: 'North Star School',
        displayName: 'North Star',
        displayNameUr: 'نارتھ سٹار',
        status: OrganizationStatus::Trial,
        timezone: 'Asia/Karachi',
        currency: 'PKR',
        defaultLocale: 'en',
        fiscalYearStartMonth: 7,
        address: null,
        city: 'Lahore',
        phone: null,
        email: 'office@north.test',
        ntn: null,
        ownerName: 'Ayesha Khan',
        ownerNameUr: null,
        ownerEmail: 'owner@north.test',
        ownerMobile: null,
        ownerLocale: 'en',
        slug: 'north-star',
        planId: (int) $plan->id,
    );

    expect($organization->status->value)->toBe('trial');
    expect(OrganizationDomain::query()->where('organization_id', $organization->id)->where('is_primary', true)->value('domain'))
        ->toBe('north-star.darsora.test');
    expect(OrganizationSubscription::query()->where('organization_id', $organization->id)->where('plan_id', $plan->id)->exists())->toBeTrue();
    expect(Role::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count())->toBe(22);

    $owner = User::query()->withoutGlobalScopes()->where('email', 'owner@north.test')->firstOrFail();
    expect($owner->organization_id)->toBe($organization->id);

    $ownerRole = Role::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('slug', 'org_owner')->firstOrFail();
    expect(UserRoleAssignment::query()->withoutGlobalScopes()->where('user_id', $owner->id)->where('role_id', $ownerRole->id)->exists())->toBeTrue();

    Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $mail): bool => $mail->eventKey === 'platform.owner_invitation');
    Event::assertDispatched(OrganizationProvisioned::class);
    expect(AuditLog::query()->where('action', 'platform.organization.provisioned')->whereNull('organization_id')->exists())->toBeTrue();
});

it('sends no invitation when provisioning rolls back', function (): void {
    $this->seed(PlanSeeder::class);
    Mail::fake();
    Event::fake([OrganizationProvisioned::class]);

    app()->instance(OrganizationSettingsApplicator::class, new class implements OrganizationSettingsApplicator
    {
        public function applyDefaults(int $organizationId): void
        {
            throw new RuntimeException('rollback');
        }
    });

    $actor = User::factory()->platformUser()->create();
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();

    expect(fn () => app(ProvisionOrganization::class)->execute(
        actorId: (int) $actor->id,
        legalName: 'Rollback School',
        displayName: 'Rollback',
        displayNameUr: null,
        status: OrganizationStatus::Active,
        timezone: 'Asia/Karachi',
        currency: 'PKR',
        defaultLocale: 'en',
        fiscalYearStartMonth: 7,
        address: null,
        city: null,
        phone: null,
        email: null,
        ntn: null,
        ownerName: 'Owner',
        ownerNameUr: null,
        ownerEmail: 'rollback@north.test',
        ownerMobile: null,
        ownerLocale: 'en',
        slug: 'rollback-school',
        planId: (int) $plan->id,
    ))->toThrow(RuntimeException::class);

    expect(Organization::query()->where('slug', 'rollback-school')->exists())->toBeFalse();
    Mail::assertNothingSent();
    Event::assertNotDispatched(OrganizationProvisioned::class);
});
