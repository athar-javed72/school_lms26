<?php

declare(strict_types=1);

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Platform\Actions\RejectSupportAccess;
use Modules\Platform\Actions\RequestSupportAccess;
use Modules\Platform\Actions\RevokeSupportAccess;
use Modules\Platform\Actions\UpdatePlan;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\PlanModule;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    $this->seed(PlanSeeder::class);
});

it('updates a plan modules list and audits the change', function (): void {
    $plan = Plan::query()->where('code', 'essential')->firstOrFail();

    $updated = app(UpdatePlan::class)->execute(
        plan: $plan,
        name: 'Essential Plus',
        description: 'Updated description for essential schools',
        maxActiveStudents: 500,
        maxBranches: 3,
        storageGb: 20,
        smsCreditsMonthly: 1000,
        isPublic: true,
        isActive: true,
        moduleKeys: ['hr', 'timetable', 'not_a_real_module'],
    );

    expect($updated->name)->toBe('Essential Plus')
        ->and($updated->max_active_students)->toBe(500)
        ->and(PlanModule::query()->where('plan_id', $plan->id)->where('module_key', 'hr')->exists())->toBeTrue()
        ->and(PlanModule::query()->where('plan_id', $plan->id)->where('module_key', 'not_a_real_module')->exists())->toBeFalse();

    assertAudited('platform.plan.updated');
});

it('rejects and revokes support access with audit and domain guards', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner->forceFill(['email' => 'support-owner@alpha.darsora.test'])->save();
    $staff = User::factory()->platformUser()->create();

    $grant = app(RequestSupportAccess::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        requesterId: (int) $staff->id,
        targetEmail: 'support-owner@alpha.darsora.test',
        durationHours: 2,
        reason: 'Owner asked for help with login recovery.',
    );

    expect(static fn () => app(RejectSupportAccess::class)->execute($grant, 'short'))
        ->toThrow(DomainRuleViolation::class);

    $rejected = app(RejectSupportAccess::class)->execute($grant->fresh(), 'Access is not needed after the password reset.');
    expect($rejected->status)->toBe(SupportAccessStatus::Rejected);
    assertAudited('platform.support_access.rejected', $rejected);

    expect(static fn () => app(RejectSupportAccess::class)->execute($rejected->fresh(), 'Already rejected once before now.'))
        ->toThrow(DomainRuleViolation::class);

    $second = app(RequestSupportAccess::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        requesterId: (int) $staff->id,
        targetEmail: 'support-owner@alpha.darsora.test',
        durationHours: 1,
        reason: 'Second request after the earlier rejection.',
    );

    $revoked = app(RevokeSupportAccess::class)->execute($second, 'Platform staff closed the ticket early.');
    expect($revoked->status)->toBe(SupportAccessStatus::Revoked)
        ->and($revoked->revoked_at)->not->toBeNull();
    assertAudited('platform.support_access.revoked', $revoked);

    expect(static fn () => app(RevokeSupportAccess::class)->execute($revoked->fresh(), 'Cannot revoke again after close.'))
        ->toThrow(DomainRuleViolation::class);
});
