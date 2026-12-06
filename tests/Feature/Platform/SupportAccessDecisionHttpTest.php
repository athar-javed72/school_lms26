<?php

declare(strict_types=1);

use Modules\Identity\Models\User;
use Modules\Platform\Actions\RequestSupportAccess;
use Modules\Platform\Enums\SupportAccessStatus;
use Tests\Support\TwoTenantFixture;

it('rejects and revokes support grants from the tenant support screen', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner->forceFill(['email' => 'owner-grants@alpha.test'])->save();
    $staff = User::factory()->platformUser()->create();

    $first = app(RequestSupportAccess::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        requesterId: (int) $staff->id,
        targetEmail: 'owner-grants@alpha.test',
        durationHours: 2,
        reason: 'Owner cannot reset password after migration.',
    );

    $second = app(RequestSupportAccess::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        requesterId: (int) $staff->id,
        targetEmail: 'owner-grants@alpha.test',
        durationHours: 1,
        reason: 'Follow-up after the first rejection message.',
    );

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/platform/support-access-grants")
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->post("http://{$host}/app/platform/support-access-grants/{$first->uuid}/reject", [
            'reason' => 'We resolved this internally without vendor help.',
        ])
        ->assertRedirect();

    expect($first->fresh()->status)->toBe(SupportAccessStatus::Rejected);
    assertAudited('platform.support_access.rejected', $first->fresh());

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->post("http://{$host}/app/platform/support-access-grants/{$second->uuid}/revoke", [
            'reason' => 'Owner no longer needs remote access for this ticket.',
        ])
        ->assertRedirect();

    expect($second->fresh()->status)->toBe(SupportAccessStatus::Revoked);
    assertAudited('platform.support_access.revoked', $second->fresh());
});
