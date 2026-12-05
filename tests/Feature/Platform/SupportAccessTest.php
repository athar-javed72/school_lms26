<?php

declare(strict_types=1);

use Modules\Audit\Models\AuditLog;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Core\Services\PiiMasker;
use Modules\Identity\Models\User;
use Modules\Platform\Actions\ApproveSupportAccess;
use Modules\Platform\Actions\EndImpersonation;
use Modules\Platform\Actions\RequestSupportAccess;
use Modules\Platform\Actions\StartImpersonation;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Models\SupportAccessGrant;
use Tests\Support\TwoTenantFixture;

it('approves support access, starts impersonation, masks restricted data, and records the end', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner->forceFill(['email' => 'owner@alpha.test'])->save();

    $staff = User::factory()->platformUser()->create();

    $grant = app(RequestSupportAccess::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        requesterId: (int) $staff->id,
        targetEmail: 'owner@alpha.test',
        durationHours: 2,
        reason: 'The owner asked us to look at a login problem.',
    );

    expect($grant->status)->toBe(SupportAccessStatus::Requested);

    inTenant($fixture->orgA, function () use ($grant, $owner): void {
        app(ApproveSupportAccess::class)->execute($grant->fresh(), (int) $owner->id);
    });

    $url = app(StartImpersonation::class)->execute($grant->fresh(), (int) $staff->id);

    $this->get($url)->assertRedirect(route('app.organization.onboarding.show'));

    $this->actingAs($owner)
        ->withSession([
            'auth.two_factor_confirmed' => true,
            'impersonator_id' => $staff->id,
            'support_grant_id' => $grant->id,
        ])
        ->get("http://{$host}/app/organization/onboarding")
        ->assertOk()
        ->assertSee(__('organization::screens.end_session'), false);

    $this->actingAs($owner)
        ->withSession([
            'auth.two_factor_confirmed' => true,
            'impersonator_id' => $staff->id,
            'support_grant_id' => $grant->id,
        ])
        ->put("http://{$host}/app/identity/password", [
            'current_password' => 'Password123!',
            'password' => 'Terrace-Lamp-Quartz-47!',
            'password_confirmation' => 'Terrace-Lamp-Quartz-47!',
        ])
        ->assertRedirect()
        ->assertSessionHas('error_code', 'core.impersonation_security_blocked');

    session(['impersonator_id' => $staff->id]);
    $masked = app(PiiMasker::class)->display('3520212345671', 'cnic', true);
    expect($masked)->not->toBe('3520212345671');
    expect(app(ImpersonationGuard::class)->masksRestricted())->toBeTrue();

    app(EndImpersonation::class)->execute((int) $grant->id, (int) $staff->id, (int) $owner->id);

    expect(AuditLog::query()->where('action', 'platform.impersonation.ended')->exists())->toBeTrue();
    expect(LoginEvent::query()->where('event', LoginEventType::ImpersonationStarted->value)->exists())->toBeTrue();
    expect(LoginEvent::query()->where('event', LoginEventType::ImpersonationEnded->value)->exists())->toBeTrue();
});

it('refuses impersonation when the grant has expired', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $staff = User::factory()->platformUser()->create();

    $grant = SupportAccessGrant::query()->create([
        'organization_id' => $fixture->orgA->id,
        'requested_by' => $staff->id,
        'target_user_id' => $owner->id,
        'status' => SupportAccessStatus::Granted,
        'reason' => 'An old request that should no longer open.',
        'requested_at' => now()->subHours(3),
        'granted_at' => now()->subHours(2),
        'expires_at' => now()->subMinute(),
    ]);

    expect(fn () => app(StartImpersonation::class)->execute($grant, (int) $staff->id))
        ->toThrow(DomainRuleViolation::class);
});
