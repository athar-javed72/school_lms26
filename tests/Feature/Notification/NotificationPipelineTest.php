<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Events\ApprovalDigestQueued;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Events\BulkOperationCompleted;
use Modules\Identity\Events\TwoFactorReset;
use Modules\Notification\Adapters\FakeSmsGateway;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Events\SmsCreditThresholdReached;
use Modules\Notification\Jobs\SendDispatch;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Models\NotificationPreference;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Models\NotificationTemplate;
use Modules\Notification\Notifications\TemplatedMail;
use Modules\Notification\Services\NotificationDispatcher;
use Modules\Notification\Support\NotificationEventRegistry;
use Modules\Notification\Support\RecipientResolverRegistry;
use Modules\Platform\Actions\RequestSupportAccess;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TwoTenantFixture;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('registers all required module events and never exposes secrets in templates', function (): void {
    $registry = app(NotificationEventRegistry::class);
    $resolvers = app(RecipientResolverRegistry::class);

    foreach ([
        'identity.otp_code',
        'identity.password_reset',
        'identity.account_locked',
        'identity.new_device',
        'identity.two_factor_reset',
        'platform.owner_invitation',
        'platform.support_access_requested',
        'approval.request_submitted',
        'approval.step_decided',
        'approval.request_decided',
        'approval.request_apply_failed',
        'approval.daily_digest',
        'core.bulk_operation_completed',
    ] as $eventKey) {
        expect($registry->has($eventKey))->toBeTrue("Missing registered event [{$eventKey}].");
        $definition = $registry->get($eventKey);

        foreach ($definition->templates as $byLocale) {
            foreach (['en', 'ur'] as $locale) {
                $body = strtolower((string) ($byLocale[$locale]['body'] ?? ''));
                expect($body)->not->toContain('{{ password }}')
                    ->not->toContain('{{ cnic }}')
                    ->not->toContain('{{ b_form }}');
            }
        }
    }

    foreach ([
        'user',
        'users_with_role_in_branch',
        'approval_step_assignees',
        'approval_requester',
        'organization_owners',
    ] as $resolverKey) {
        expect($resolvers->has($resolverKey))->toBeTrue("Missing resolver [{$resolverKey}].");
    }

    expect($registry->get('identity.otp_code')->isCritical)->toBeTrue()
        ->and($registry->get('identity.otp_code')->isUrgent)->toBeTrue()
        ->and($registry->get('identity.password_reset')->isCritical)->toBeTrue()
        ->and($registry->get('identity.password_reset')->isUrgent)->toBeTrue()
        ->and($registry->get('platform.owner_invitation')->isCritical)->toBeTrue()
        ->and($registry->get('platform.owner_invitation')->isUrgent)->toBeTrue();
});

it('applies organization rule overrides and ignores opt-out on critical events', function (): void {
    $fixture = TwoTenantFixture::create();
    Mail::fake();

    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal->forceFill(['locale' => 'ur', 'mobile_e164' => '+923001112233'])->save();

    inTenant($fixture->orgA, static function () use ($principal): void {
        NotificationProvider::factory()->driver('fake')->create();

        // Non-critical opt-out skips in-app for support access request.
        NotificationPreference::factory()
            ->forUser((int) $principal->id)
            ->optOut('platform.support_access_requested', NotificationChannel::InApp)
            ->create();

        // Critical opt-out on two_factor_reset is ignored.
        NotificationPreference::factory()
            ->forUser((int) $principal->id)
            ->optOut('identity.two_factor_reset', NotificationChannel::InApp)
            ->create();

        // Organization rule adds email + in_app and disables support_access_requested when overridden.
        NotificationRule::factory()->forEvent('platform.support_access_requested')->create([
            'channels' => ['in_app', 'email'],
            'recipient_resolvers' => ['user'],
            'is_enabled' => true,
        ]);
    });

    app(RequestSupportAccess::class)->execute(
        organizationId: (int) $fixture->orgA->id,
        requesterId: (int) platformSuperAdmin()->id,
        targetEmail: (string) $principal->email,
        durationHours: 2,
        reason: 'Investigating ticket #1042 for branch user',
    );

    inTenant($fixture->orgA, static function () use ($principal, $owner): void {
        $inApp = NotificationDispatch::query()
            ->where('event_key', 'platform.support_access_requested')
            ->where('channel', NotificationChannel::InApp->value)
            ->where('recipient_id', $principal->id)
            ->firstOrFail();

        $email = NotificationDispatch::query()
            ->where('event_key', 'platform.support_access_requested')
            ->where('channel', NotificationChannel::Email->value)
            ->where('recipient_id', $principal->id)
            ->firstOrFail();

        expect($inApp->status)->toBe(DispatchStatus::SkippedPreference)
            ->and($email->status)->toBe(DispatchStatus::Sent)
            ->and($email->locale)->toBe('ur')
            ->and($email->rendered_subject)->toContain('سپورٹ');

        // Critical event ignores opt-out and still delivers in-app.
        app(NotificationDispatcher::class)->dispatch(new TwoFactorReset(
            organizationId: (int) $owner->organization_id,
            userId: (int) $principal->id,
        ));

        $criticalInApp = NotificationDispatch::query()
            ->where('event_key', 'identity.two_factor_reset')
            ->where('channel', NotificationChannel::InApp->value)
            ->where('recipient_id', $principal->id)
            ->firstOrFail();

        expect($criticalInApp->status)->toBe(DispatchStatus::Delivered)
            ->and($criticalInApp->locale)->toBe('ur')
            ->and($criticalInApp->rendered_body)->toContain('دو مرحلہ تصدیق');
    });

    Mail::assertSent(TemplatedMail::class, 2);
});

it('resolves role holders in branch, organization owners, and approval recipients without duplicates', function (): void {
    $fixture = TwoTenantFixture::create();
    RegistersTestApprovalType::register();

    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $principalB1 = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    // Same person also has org_owner role to verify per-channel deduplication.
    ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1'], user: $principalB1);
    $principalB2 = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch2']);
    $requester = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($fixture, $requester, $principalB1, $principalB2, $owner): void {
        $resolvers = app(RecipientResolverRegistry::class);

        $branchPrincipals = $resolvers->resolveAll([
            ['key' => 'users_with_role_in_branch', 'config' => ['roles' => ['principal']]],
        ], new stdClass, ['branch_id' => $fixture->tenantA['branch1']->id]);

        $branchPrincipalIds = array_map(static fn (ResolvedRecipient $r): ?int => $r->userId, $branchPrincipals);
        expect($branchPrincipalIds)->toContain((int) $principalB1->id)
            ->not->toContain((int) $principalB2->id);

        $deduped = $resolvers->resolveAll([
            ['key' => 'users_with_role_in_branch', 'config' => ['roles' => ['principal']]],
            'organization_owners',
        ], new stdClass, ['branch_id' => $fixture->tenantA['branch1']->id]);

        $dedupedIds = array_map(static fn (ResolvedRecipient $r): ?int => $r->userId, $deduped);
        expect($dedupedIds)->toHaveCount(2)
            ->toContain((int) $owner->id)
            ->toContain((int) $principalB1->id);

        // Approval submission resolves approval_step_assignees (branch 1 principal).
        $approvalRequest = app(SubmitApprovalRequest::class)->execute(
            requester: $requester,
            requestType: 'test_approval',
            payload: ['note' => 'Notify approver'],
            title: 'Test waiver',
            branchId: (int) $fixture->tenantA['branch1']->id,
        );

        $submittedDispatch = NotificationDispatch::query()
            ->where('event_key', 'approval.request_submitted')
            ->where('source_id', $approvalRequest->id)
            ->where('channel', NotificationChannel::InApp->value)
            ->first();

        expect($submittedDispatch)->not->toBeNull()
            ->and($submittedDispatch?->recipient_id)->toBe((int) $principalB1->id)
            ->and($submittedDispatch?->status)->toBe(DispatchStatus::Delivered);

        $inAppRow = DatabaseNotification::query()
            ->where('organization_id', $fixture->orgA->id)
            ->where('notifiable_id', $principalB1->id)
            ->where('type', 'approval.request_submitted')
            ->first();

        expect($inAppRow)->not->toBeNull();
    });
});

it('holds non-urgent SMS during quiet hours and releases at 07:00 organization time (AC-NTF-02)', function (): void {
    // 22:30 Asia/Karachi = 17:30 UTC. Freeze before fixture creation so starts_on dates align.
    $night = CarbonImmutable::create(2026, 12, 22, 22, 30, 0, 'Asia/Karachi');
    CarbonImmutable::setTestNow($night);

    $fixture = TwoTenantFixture::create();
    $user = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $user->forceFill(['mobile_e164' => '+923001234567'])->save();

    inTenant($fixture->orgA, static function () use ($fixture, $user): void {
        NotificationProvider::factory()->driver('fake')->create();
        NotificationTemplate::factory()->forEvent('core.bulk_operation_completed', NotificationChannel::Sms, 'en')->create([
            'body' => 'Bulk {{ operation_type }} finished ({{ status }}).',
        ]);

        NotificationRule::factory()->forEvent('core.bulk_operation_completed')->create([
            'channels' => ['sms', 'in_app'],
            'recipient_resolvers' => ['user'],
            'is_enabled' => true,
            'quiet_hours_exempt' => false,
        ]);

        app(NotificationDispatcher::class)->dispatch(new BulkOperationCompleted(
            organizationId: (int) $fixture->orgA->id,
            bulkOperationId: 55,
            bulkOperationUuid: '01JF0000000000000000000055',
            operationType: 'student_import',
            status: BulkOperationStatus::Completed,
            userId: (int) $user->id,
        ));
    });

    /** @var FakeSmsGateway $fakeSms */
    $fakeSms = app(FakeSmsGateway::class);
    expect($fakeSms->sent)->toBeEmpty();

    inTenant($fixture->orgA, static function (): void {
        $sms = NotificationDispatch::query()
            ->where('event_key', 'core.bulk_operation_completed')
            ->where('channel', NotificationChannel::Sms->value)
            ->firstOrFail();

        $inApp = NotificationDispatch::query()
            ->where('event_key', 'core.bulk_operation_completed')
            ->where('channel', NotificationChannel::InApp->value)
            ->firstOrFail();

        $expectedReleaseUtc = CarbonImmutable::create(2026, 12, 23, 7, 0, 0, 'Asia/Karachi')->setTimezone('UTC');

        expect($sms->status)->toBe(DispatchStatus::HeldQuietHours)
            ->and($sms->scheduled_for?->format('Y-m-d H:i:s'))->toBe($expectedReleaseUtc->format('Y-m-d H:i:s'))
            ->and($inApp->status)->toBe(DispatchStatus::Delivered);
    });

    // At 06:59 org time, command does not release yet.
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 23, 6, 59, 0, 'Asia/Karachi'));
    Artisan::call('notifications:release-quiet-hours', ['--organization' => $fixture->orgA->id]);
    expect($fakeSms->sent)->toBeEmpty();

    // At 07:00 org time, command releases and sends.
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 23, 7, 0, 0, 'Asia/Karachi'));
    Artisan::call('notifications:release-quiet-hours', ['--organization' => $fixture->orgA->id]);

    expect($fakeSms->successful())->toHaveCount(1);

    inTenant($fixture->orgA, static function (): void {
        $sms = NotificationDispatch::query()
            ->where('event_key', 'core.bulk_operation_completed')
            ->where('channel', NotificationChannel::Sms->value)
            ->firstOrFail();

        expect($sms->status)->toBe(DispatchStatus::Sent);
    });
});

it('deduplicates same event, recipient, channel, and source record within 10 minutes', function (): void {
    $start = CarbonImmutable::create(2026, 12, 22, 12, 0, 0, 'Asia/Karachi');
    CarbonImmutable::setTestNow($start);

    $fixture = TwoTenantFixture::create();
    $user = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($fixture, $user): void {
        $event = new BulkOperationCompleted(
            organizationId: (int) $fixture->orgA->id,
            bulkOperationId: 77,
            bulkOperationUuid: '01JF0000000000000000000077',
            operationType: 'student_import',
            status: BulkOperationStatus::Completed,
            userId: (int) $user->id,
        );

        $dispatcher = app(NotificationDispatcher::class);
        $first = $dispatcher->dispatch($event);
        $second = $dispatcher->dispatch($event);

        expect($first[0]->fresh()?->status)->toBe(DispatchStatus::Delivered)
            ->and($second[0]->fresh()?->status)->toBe(DispatchStatus::SkippedDuplicate);

        // After 11 minutes, the same event sends again.
        CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 22, 12, 11, 0, 'Asia/Karachi'));
        $third = $dispatcher->dispatch($event);

        expect($third[0]->fresh()?->status)->toBe(DispatchStatus::Delivered);
    });
});

it('warns owners at 80% and 100% SMS credits and blocks non-urgent SMS while allowing urgent OTP', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 22, 12, 0, 0, 'Asia/Karachi'));

    $fixture = TwoTenantFixture::create();
    Mail::fake();
    Event::fake([SmsCreditThresholdReached::class]);

    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $staff = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $staff->forceFill(['mobile_e164' => '+923007654321'])->save();

    $plan = Plan::query()->create([
        'code' => 'sms-cap-test',
        'name' => 'SMS Cap Test',
        'currency' => 'PKR',
        'sms_credits_monthly' => 5,
        'is_public' => false,
        'is_active' => true,
    ]);

    OrganizationSubscription::query()->create([
        'organization_id' => $fixture->orgA->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_on' => now()->toDateString(),
    ]);

    inTenant($fixture->orgA, static function () use ($fixture, $staff, $owner): void {
        NotificationProvider::factory()->driver('fake')->create();
        NotificationTemplate::factory()->forEvent('core.bulk_operation_completed', NotificationChannel::Sms, 'en')->create([
            'body' => 'Bulk {{ operation_type }} finished ({{ status }}).',
        ]);

        // Seed 4 segments already used this month (80% of 5).
        NotificationDispatch::factory()->status(DispatchStatus::Sent)->create([
            'channel' => NotificationChannel::Sms->value,
            'segments' => 4,
            'created_at' => CarbonImmutable::now()->subHour(),
        ]);

        NotificationRule::factory()->forEvent('core.bulk_operation_completed')->create([
            'channels' => ['sms'],
            'recipient_resolvers' => ['user'],
            'is_enabled' => true,
        ]);

        $dispatcher = app(NotificationDispatcher::class);

        // 5th segment pushes usage to 100% -> threshold 100 event fires, message sends.
        $allowed = $dispatcher->dispatch(new BulkOperationCompleted(
            organizationId: (int) $fixture->orgA->id,
            bulkOperationId: 88,
            bulkOperationUuid: '01JF0000000000000000000088',
            operationType: 'export',
            status: BulkOperationStatus::Completed,
            userId: (int) $staff->id,
        ));
        expect($allowed[0]->fresh()?->status)->toBe(DispatchStatus::Sent);

        // Next non-urgent SMS is blocked by quota.
        $blocked = $dispatcher->dispatch(new BulkOperationCompleted(
            organizationId: (int) $fixture->orgA->id,
            bulkOperationId: 89,
            bulkOperationUuid: '01JF0000000000000000000089',
            operationType: 'export',
            status: BulkOperationStatus::Completed,
            userId: (int) $staff->id,
        ));
        expect($blocked[0]->fresh()?->status)->toBe(DispatchStatus::SkippedQuota);

        // Urgent OTP SMS bypasses the 100% quota block and travels on critical queue.
        Queue::fake([SendDispatch::class]);
        $otp = $dispatcher->dispatchEventKey(
            'identity.otp_code',
            ['code' => '482913', 'minutes' => 5],
            $staff,
            [
                'recipients' => [ResolvedRecipient::fromUser($staff)],
                'channels' => ['sms'],
                'dedupe_salt' => 'otp-quota-test',
            ],
        );

        expect($otp[0]->status)->toBe(DispatchStatus::Queued)
            ->and($otp[0]->rendered_body)->toContain('******')
            ->and($otp[0]->rendered_body)->not->toContain('482913');

        Queue::assertPushedOn(SendDispatch::CRITICAL_QUEUE, SendDispatch::class);

        // Verify the warning event notifies organization owners when dispatched.
        $thresholdDispatches = $dispatcher->dispatch(new SmsCreditThresholdReached(
            organizationId: (int) $fixture->orgA->id,
            percent: 80,
            used: 4,
            limit: 5,
        ));
        expect(array_map(static fn (NotificationDispatch $d): int => $d->recipient_id, $thresholdDispatches))
            ->toContain((int) $owner->id);
    });

    Event::assertDispatched(SmsCreditThresholdReached::class, static fn (SmsCreditThresholdReached $e): bool => $e->percent === 100);
});

it('dispatches notifications only after transaction commit and delivers approval daily digest in-app', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($fixture, $user): void {
        try {
            DB::transaction(static function () use ($fixture, $user): void {
                event(new TwoFactorReset(
                    organizationId: (int) $fixture->orgA->id,
                    userId: (int) $user->id,
                ));

                throw new RuntimeException('Rollback business transaction');
            });
        } catch (RuntimeException) {
            // Expected rollback.
        }

        expect(NotificationDispatch::query()->where('event_key', 'identity.two_factor_reset')->count())->toBe(0);

        event(new ApprovalDigestQueued($user, [10, 11], (int) $fixture->orgA->id));

        $digest = NotificationDispatch::query()
            ->where('event_key', 'approval.daily_digest')
            ->where('recipient_id', $user->id)
            ->firstOrFail();

        expect($digest->channel)->toBe(NotificationChannel::InApp)
            ->and($digest->status)->toBe(DispatchStatus::Delivered)
            ->and($digest->rendered_body)->toContain('2');
    });
});
