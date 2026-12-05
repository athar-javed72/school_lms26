<?php

declare(strict_types=1);

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Actions\ApplySingleSchoolSetup;
use Modules\Organization\Actions\CreateBranch;
use Modules\Organization\Actions\DeactivateBranch;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\OrganizationOnboardingStep;
use Modules\Organization\Support\BranchDeactivationCheck;
use Modules\Organization\Support\BranchDeactivationRegistry;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;
use Tests\Support\TwoTenantFixture;

it('blocks a new branch when the plan limit is reached', function (): void {
    $this->seed(PlanSeeder::class);
    $fixture = TwoTenantFixture::create();
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();
    $plan->forceFill(['max_branches' => 2])->save();

    OrganizationSubscription::query()->create([
        'organization_id' => $fixture->orgA->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_on' => now()->toDateString(),
    ]);

    actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    expect(fn () => app(CreateBranch::class)->execute(
        institution: $fixture->tenantA['institution'],
        code: 'NEW',
        name: 'New branch',
        nameUr: null,
        address: null,
        city: 'Lahore',
        phone: null,
        wings: ['combined'],
    ))->toThrow(DomainRuleViolation::class);
});

it('blocks branch deactivation when a registered check still applies', function (): void {
    $fixture = TwoTenantFixture::create();
    actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    app(BranchDeactivationRegistry::class)->register(new class implements BranchDeactivationCheck
    {
        public function blockingReason(Branch $branch): ?string
        {
            return 'organization::errors.branch_deactivation_blocked';
        }
    });

    expect(fn () => app(DeactivateBranch::class)->execute(
        $fixture->tenantA['branch1'],
        'The campus is closing after the term.',
    ))->toThrow(DomainRuleViolation::class);
});

it('creates one institution and one branch on the single-school onboarding path', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $beforeInstitutions = Institution::query()->count();
    $beforeBranches = Branch::query()->count();

    app(ApplySingleSchoolSetup::class)->execute(
        organization: $fixture->orgA,
        userId: (int) $user->id,
        name: 'North Star',
        type: InstitutionType::School,
        curriculum: InstitutionCurriculum::National,
    );

    expect(Institution::query()->count())->toBe($beforeInstitutions + 1);
    expect(Branch::query()->count())->toBe($beforeBranches + 1);
    expect(OrganizationOnboardingStep::query()->where('step_key', 'institutions')->exists())->toBeTrue();
    expect(OrganizationOnboardingStep::query()->where('step_key', 'branches')->exists())->toBeTrue();
});
