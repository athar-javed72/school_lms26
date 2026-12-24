<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Adapters\Dns\FakeDnsResolver;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Notification\Adapters\FakeSmsGateway;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDeliveryAttempt;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Models\NotificationPreference;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Models\NotificationTemplate;
use Modules\Settings\Models\PlatformSetting;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('serves SCR-NTF-001 notification centre with unread-first ordering, mark read, and safe redirect', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = 'http://'.$fixture->tenantA['domain']->domain;
    $user = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $other = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);

    $unreadId = (string) Str::uuid();
    $readId = (string) Str::uuid();
    $otherId = (string) Str::uuid();

    DatabaseNotification::query()->create([
        'id' => $readId,
        'organization_id' => $fixture->orgA->id,
        'type' => 'core.bulk_operation_completed',
        'notifiable_type' => 'user',
        'notifiable_id' => $user->id,
        'data' => ['title' => 'Read Notice', 'body' => 'Already read', 'url' => null],
        'read_at' => now()->subMinute(),
    ]);

    DatabaseNotification::query()->create([
        'id' => $unreadId,
        'organization_id' => $fixture->orgA->id,
        'type' => 'approval.daily_digest',
        'notifiable_type' => 'user',
        'notifiable_id' => $user->id,
        'data' => ['title' => 'Unread Digest', 'body' => 'Pending items', 'url' => '/app/approval/inbox'],
        'read_at' => null,
    ]);

    DatabaseNotification::query()->create([
        'id' => $otherId,
        'organization_id' => $fixture->orgA->id,
        'type' => 'approval.daily_digest',
        'notifiable_type' => 'user',
        'notifiable_id' => $other->id,
        'data' => ['title' => 'Other User Notice', 'body' => 'Private'],
        'read_at' => null,
    ]);

    $this->actingAs($user)
        ->get($host.'/app/notification/notifications')
        ->assertOk()
        ->assertSee('data-notification-bell', false)
        ->assertSeeInOrder(['Unread Digest', 'Read Notice'])
        ->assertDontSee('Other User Notice');

    $this->actingAs($user)
        ->get($host.'/app/notification/notifications?filter=unread')
        ->assertOk()
        ->assertSee('Unread Digest')
        ->assertDontSee('Read Notice');

    // Open redirect is ignored; local path redirect works and marks unread as read.
    $this->actingAs($user)
        ->post($host.'/app/notification/notifications/'.$unreadId.'/read', ['redirect' => 'https://evil.example/phish'])
        ->assertRedirect($host.'/app/notification/notifications');

    expect(DatabaseNotification::query()->findOrFail($unreadId)->read_at)->not->toBeNull()
        ->and(DatabaseNotification::query()->findOrFail($otherId)->read_at)->toBeNull();

    // Mark all read only marks the acting user's unread rows.
    $secondId = (string) Str::uuid();
    DatabaseNotification::query()->create([
        'id' => $secondId,
        'organization_id' => $fixture->orgA->id,
        'type' => 'approval.daily_digest',
        'notifiable_type' => 'user',
        'notifiable_id' => $user->id,
        'data' => ['title' => 'Second Unread', 'body' => 'Check me'],
        'read_at' => null,
    ]);

    $this->actingAs($user)
        ->post($host.'/app/notification/notifications/read-all')
        ->assertRedirect($host.'/app/notification/notifications');

    expect(DatabaseNotification::query()->findOrFail($secondId)->read_at)->not->toBeNull()
        ->and(DatabaseNotification::query()->findOrFail($otherId)->read_at)->toBeNull();
});

it('serves SCR-NTF-002 preferences for app and platform portals with critical events locked on', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = 'http://'.$fixture->tenantA['domain']->domain;
    $staff = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->actingAs($staff)
        ->get($host.'/app/notification/preferences')
        ->assertOk()
        ->assertSee('Sign-in and security')
        ->assertSee('Support access requested')
        ->assertSee('Sign-in code')
        ->assertSee('Locked on');

    $this->actingAs($staff)
        ->put($host.'/app/notification/preferences', [
            'channels' => [
                'platform.support_access_requested' => ['in_app' => '0', 'email' => '1'],
                'identity.otp_code' => ['sms' => '0'],
            ],
        ])
        ->assertRedirect($host.'/app/notification/preferences');

    inTenant($fixture->orgA, static function () use ($staff): void {
        expect(NotificationPreference::query()->where('user_id', $staff->id)->where('event_key', 'platform.support_access_requested')->where('channel', 'in_app')->where('is_enabled', false)->exists())->toBeTrue()
            ->and(NotificationPreference::query()->where('user_id', $staff->id)->where('event_key', 'identity.otp_code')->exists())->toBeFalse();
    });

    // Platform portal preferences + centre.
    Tenancy::forget();
    $platformHost = 'http://'.config('darsora.hosts.platform');
    $superAdmin = platformSuperAdmin();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->get($platformHost.'/platform/notification/notifications')
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->get($platformHost.'/platform/notification/preferences')
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->put($platformHost.'/platform/notification/preferences', [
            'channels' => ['core.bulk_operation_completed' => ['in_app' => '0']],
        ])
        ->assertRedirect($platformHost.'/platform/notification/preferences');

    expect($superAdmin->fresh()?->preferenceBag()['notification_opt_outs']['core.bulk_operation_completed'] ?? [])
        ->toContain('in_app');
});

it('manages templates on SCR-NTF-003 and SCR-NTF-004 with validation, permissions, and auditing', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    $teacher = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($teacher)->get($host.'/app/notification/templates')->assertForbidden();
    $this->actingAs($teacher)->get($host.'/app/notification/templates/identity.otp_code/sms/edit')->assertForbidden();

    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->actingAs($admin)->get($host.'/app/notification/templates')->assertOk();
    $this->actingAs($admin)->get($host.'/app/notification/templates/identity.otp_code/sms/edit')->assertOk();
    $this->actingAs($admin)->get($host.'/app/notification/templates/unknown.event/sms/edit')->assertNotFound();

    // Validation failure (empty Urdu body) -> 422/redirect with errors.
    $this->actingAs($admin)
        ->put($host.'/app/notification/templates/identity.otp_code/sms', [
            'en' => ['body' => 'Code: {{ code }}'],
            'ur' => ['body' => ''],
        ])
        ->assertSessionHasErrors('ur.body');

    // Missing required sensitive placeholder {{ code }} rejected via DomainRuleViolation toast.
    $this->actingAs($admin)
        ->put($host.'/app/notification/templates/identity.otp_code/sms', [
            'en' => ['body' => 'Your code is missing'],
            'ur' => ['body' => 'کوڈ {{ code }} ہے'],
        ])
        ->assertRedirect();

    inTenant($fixture->orgA, static function (): void {
        expect(NotificationTemplate::query()->where('event_key', 'identity.otp_code')->count())->toBe(0);
    });

    // Valid custom English & Urdu template saves override and writes audit entries.
    $this->actingAs($admin)
        ->put($host.'/app/notification/templates/identity.otp_code/sms', [
            'en' => ['body' => 'School code {{ code }} valid for {{ minutes }} mins.'],
            'ur' => ['body' => 'اسکول کوڈ {{ code }} صرف {{ minutes }} منٹ کے لیے ہے۔'],
        ])
        ->assertRedirect($host.'/app/notification/templates/identity.otp_code/sms/edit');

    inTenant($fixture->orgA, static function (): void {
        $en = NotificationTemplate::query()->where('event_key', 'identity.otp_code')->where('locale', 'en')->firstOrFail();
        assertAudited('notification.template.created', $en);
    });

    // Reset removes overrides and audits deletion.
    $this->actingAs($admin)
        ->delete($host.'/app/notification/templates/identity.otp_code/sms')
        ->assertRedirect($host.'/app/notification/templates/identity.otp_code/sms/edit');

    inTenant($fixture->orgA, static function (): void {
        expect(NotificationTemplate::query()->withTrashed()->where('event_key', 'identity.otp_code')->count())->toBe(0);
        assertAudited('notification.template.deleted');
    });
});

it('manages rules on SCR-NTF-005 while keeping critical events locked on', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    $teacher = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($teacher)->get($host.'/app/notification/rules')->assertForbidden();
    $this->actingAs($teacher)->put($host.'/app/notification/rules/core.bulk_operation_completed', [
        'channels' => ['in_app'],
        'recipients' => ['user'],
    ])->assertForbidden();

    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($admin)->get($host.'/app/notification/rules')->assertOk();

    // Critical event cannot be disabled or exempted via rule editor.
    $this->actingAs($admin)
        ->put($host.'/app/notification/rules/identity.two_factor_reset', [
            'is_enabled' => '0',
            'quiet_hours_exempt' => '1',
            'channels' => ['email'],
            'recipients' => ['user'],
        ])
        ->assertRedirect($host.'/app/notification/rules#rule-identity-two_factor_reset');

    inTenant($fixture->orgA, static function (): void {
        $rule = NotificationRule::query()->where('event_key', 'identity.two_factor_reset')->firstOrFail();
        expect($rule->is_enabled)->toBeTrue()
            ->and($rule->quiet_hours_exempt)->toBeFalse();
        assertAudited('notification.rule.created', $rule);
    });

    // Non-critical event can be disabled and quiet-hours exempted.
    $this->actingAs($admin)
        ->put($host.'/app/notification/rules/core.bulk_operation_completed', [
            'is_enabled' => '0',
            'quiet_hours_exempt' => '1',
            'channels' => ['in_app'],
            'recipients' => ['user', 'organization_owners'],
        ])
        ->assertRedirect($host.'/app/notification/rules#rule-core-bulk_operation_completed');

    inTenant($fixture->orgA, static function (): void {
        $rule = NotificationRule::query()->where('event_key', 'core.bulk_operation_completed')->firstOrFail();
        expect($rule->is_enabled)->toBeFalse()
            ->and($rule->quiet_hours_exempt)->toBeTrue()
            ->and($rule->recipient_resolvers)->toBe(['user', 'organization_owners']);
        assertAudited('notification.rule.created', $rule);
    });
});

it('manages SMS providers on SCR-NTF-006 and SCR-NTF-007 with credential masking, 404 isolation, and auditing', function (): void {
    $fixture = TwoTenantFixture::create();
    app(FakeDnsResolver::class)->set('jazz.example.test', ['93.184.216.34']);
    $hostA = 'http://'.$fixture->tenantA['domain']->domain;
    $hostB = 'http://'.$fixture->tenantB['domain']->domain;

    $teacher = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($teacher)->get($hostA.'/app/notification/providers')->assertForbidden();

    $itAdminA = ActsAsRole::perform('it_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $itAdminA->forceFill(['mobile_e164' => '+923001122334'])->save();

    $this->actingAs($itAdminA)->get($hostA.'/app/notification/providers')->assertOk();
    $this->actingAs($itAdminA)->get($hostA.'/app/notification/providers/create')->assertOk();

    // Validation failure on bad JSON.
    $this->actingAs($itAdminA)->post($hostA.'/app/notification/providers', [
        'name' => 'Bad Gateway',
        'driver' => 'http',
        'credentials' => '{invalid-json',
    ])->assertSessionHasErrors('credentials');

    $bearerValue = 'demo-bearer-val';
    $dlrValue = 'webhook-dlr-check-one';

    $this->actingAs($itAdminA)->post($hostA.'/app/notification/providers', [
        'name' => 'JazzSMS',
        'driver' => 'http',
        'sender' => 'DARSORA',
        'is_primary' => '1',
        'is_fallback' => '0',
        'is_active' => '1',
        'rate_limit_per_minute' => 60,
        'credentials' => json_encode([
            'method' => 'POST',
            'url' => 'https://jazz.example.test/send',
            'auth' => ['type' => 'bearer', 'token' => $bearerValue],
            'success' => ['http_status' => [200]],
            'message_id_path' => 'id',
        ], JSON_THROW_ON_ERROR),
        'webhook_token' => $dlrValue,
    ])->assertRedirect($hostA.'/app/notification/providers');

    $providerA = inTenant($fixture->orgA, static function () use ($bearerValue): NotificationProvider {
        $provider = NotificationProvider::query()->where('name', 'JazzSMS')->firstOrFail();
        assertAudited('notification.provider.created', $provider);
        $credAudit = assertAudited('notification.provider.credentials_changed', $provider);
        expect(json_encode($credAudit->new_values))->not->toContain($bearerValue);

        return $provider;
    });

    // Credentials are never rendered back in index or edit HTML.
    $this->actingAs($itAdminA)->get($hostA.'/app/notification/providers')
        ->assertOk()
        ->assertSee('JazzSMS')
        ->assertDontSee($bearerValue)
        ->assertDontSee($dlrValue);

    $this->actingAs($itAdminA)->get($hostA.'/app/notification/providers/'.$providerA->uuid.'/edit')
        ->assertOk()
        ->assertDontSee($bearerValue)
        ->assertDontSee($dlrValue);

    // Update leaving credentials blank preserves stored secrets.
    $this->actingAs($itAdminA)->put($hostA.'/app/notification/providers/'.$providerA->uuid, [
        'name' => 'JazzSMS Updated',
        'driver' => 'http',
        'sender' => 'DARSORA',
        'is_primary' => '1',
        'is_active' => '1',
        'credentials' => '',
    ])->assertRedirect($hostA.'/app/notification/providers');

    inTenant($fixture->orgA, static function () use ($providerA, $bearerValue): void {
        $fresh = $providerA->fresh();
        expect($fresh?->name)->toBe('JazzSMS Updated')
            ->and($fresh?->credentials['auth']['token'] ?? null)->toBe($bearerValue);
        assertAudited('notification.provider.updated', $providerA);
    });

    // SCR-NTF-007 test send to acting user's own mobile.
    Http::fake([
        'https://jazz.example.test/send' => Http::response(['id' => 'test-123'], 200),
    ]);

    $this->actingAs($itAdminA)->post($hostA.'/app/notification/providers/'.$providerA->uuid.'/test')
        ->assertRedirect($hostA.'/app/notification/providers');

    Http::assertSentCount(1);
    inTenant($fixture->orgA, static function () use ($providerA): void {
        expect($providerA->fresh()?->last_test_status)->toBe('ok');
    });

    // Cross-tenant 404 on edit, update, test, delete.
    $itAdminB = ActsAsRole::perform('it_admin', $fixture->orgB, $fixture->tenantB['branch1']);
    $this->actingAs($itAdminB)->get($hostB.'/app/notification/providers/'.$providerA->uuid.'/edit')->assertNotFound();
    $this->actingAs($itAdminB)->post($hostB.'/app/notification/providers/'.$providerA->uuid.'/test')->assertNotFound();

    // IT admin lacks delete permission (only org_owner / org_admin), gets 403; org_admin can delete.
    $this->actingAs($itAdminA)->delete($hostA.'/app/notification/providers/'.$providerA->uuid)->assertForbidden();

    $orgAdminA = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($orgAdminA)->delete($hostA.'/app/notification/providers/'.$providerA->uuid)
        ->assertRedirect($hostA.'/app/notification/providers');

    inTenant($fixture->orgA, static function () use ($providerA): void {
        expect(NotificationProvider::query()->find($providerA->id))->toBeNull();
        assertAudited('notification.provider.deleted', $providerA);
    });
});

it('serves SCR-NTF-008 delivery log with filters, attempts, resend, 403, and 404 isolation', function (): void {
    $fixture = TwoTenantFixture::create();
    $hostA = 'http://'.$fixture->tenantA['domain']->domain;
    $hostB = 'http://'.$fixture->tenantB['domain']->domain;

    $teacher = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($teacher)->get($hostA.'/app/notification/delivery-logs')->assertForbidden();

    $failedDispatch = null;
    $sensitiveFailedDispatch = null;

    inTenant($fixture->orgA, static function () use ($fixture, &$failedDispatch, &$sensitiveFailedDispatch): void {
        $failedDispatch = NotificationDispatch::factory()->status(DispatchStatus::Failed)->create([
            'branch_id' => $fixture->tenantA['branch1']->id,
            'event_key' => 'core.bulk_operation_completed',
            'channel' => NotificationChannel::Sms->value,
            'recipient_address' => '+923001230001',
            'rendered_body' => 'Import finished',
        ]);

        NotificationDeliveryAttempt::factory()->failed('Gateway timeout')->create([
            'notification_dispatch_id' => $failedDispatch->id,
            'attempt_no' => 1,
        ]);

        $sensitiveFailedDispatch = NotificationDispatch::factory()->status(DispatchStatus::Failed)->create([
            'branch_id' => $fixture->tenantA['branch1']->id,
            'event_key' => 'identity.otp_code',
            'channel' => NotificationChannel::Sms->value,
            'recipient_address' => '+923001230002',
            'rendered_body' => '****** is your Darsora verification code.',
        ]);
    });

    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->actingAs($admin)
        ->get($hostA.'/app/notification/delivery-logs?status=failed&recipient=0001')
        ->assertOk()
        ->assertSee('+923001230001')
        ->assertDontSee('+923001230002');

    $this->actingAs($admin)
        ->get($hostA.'/app/notification/delivery-logs/'.$failedDispatch->id)
        ->assertOk()
        ->assertSee('Import finished')
        ->assertSee('Gateway timeout');

    // Resend failed non-sensitive dispatch creates a new copy and audits it.
    inTenant($fixture->orgA, static function (): void {
        NotificationProvider::factory()->driver('fake')->create();
    });

    $this->actingAs($admin)
        ->post($hostA.'/app/notification/delivery-logs/'.$failedDispatch->id.'/resend')
        ->assertRedirect();

    inTenant($fixture->orgA, static function () use ($failedDispatch): void {
        $copy = NotificationDispatch::query()->whereKeyNot($failedDispatch->id)
            ->where('event_key', 'core.bulk_operation_completed')
            ->firstOrFail();

        expect($copy->status)->toBe(DispatchStatus::Sent);
        assertAudited('notification.dispatch.resent', $copy);
    });

    // Sensitive OTP dispatch cannot be resent (redirects with error toast, no copy created).
    $this->actingAs($admin)
        ->post($hostA.'/app/notification/delivery-logs/'.$sensitiveFailedDispatch->id.'/resend')
        ->assertRedirect()
        ->assertSessionHas('toast');

    inTenant($fixture->orgA, static function (): void {
        expect(NotificationDispatch::query()->where('event_key', 'identity.otp_code')->count())->toBe(1);
    });

    // Cross-tenant 404.
    $adminB = ActsAsRole::perform('org_admin', $fixture->orgB, $fixture->tenantB['branch1']);
    $this->actingAs($adminB)->get($hostB.'/app/notification/delivery-logs/'.$failedDispatch->id)->assertNotFound();
});

it('estimates and publishes staff broadcasts on SCR-NTF-009 via BulkOperation', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 22, 12, 0, 0, 'Asia/Karachi'));

    try {
        $fixture = TwoTenantFixture::create();
        $host = 'http://'.$fixture->tenantA['domain']->domain;

        $teacherB1 = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
        $teacherB1->forceFill(['mobile_e164' => '+923001110001', 'locale' => 'ur'])->save();

        $teacherB2 = ActsAsRole::perform('class_teacher', $fixture->orgA, $fixture->tenantA['branch2']);
        $teacherB2->forceFill(['mobile_e164' => '+923001110002', 'locale' => 'en'])->save();

        // Teacher cannot access broadcast composer.
        $this->actingAs($teacherB1)->get($host.'/app/notification/broadcasts/create')->assertForbidden();

        // Accountant granted only notification.broadcast.create (not publish) can compose and estimate, but publish is 403.
        $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
        inTenant($fixture->orgA, static function () use ($accountant, $fixture): void {
            $createPermission = Permission::query()->where('key', 'notification.broadcast.create')->firstOrFail();
            UserPermissionOverride::query()->create([
                'user_id' => $accountant->id,
                'permission_id' => $createPermission->id,
                'effect' => 'grant',
                'scope_type' => 'branch',
                'scope_id' => $fixture->tenantA['branch1']->id,
                'reason' => 'Allow composing branch broadcasts',
                'granted_by' => $accountant->id,
            ]);
        });
        $this->actingAs($accountant)->get($host.'/app/notification/broadcasts/create')->assertOk();

        $this->actingAs($accountant)->post($host.'/app/notification/broadcasts/estimate', [
            'roles' => ['class_teacher'],
            'branch_id' => $fixture->tenantA['branch1']->id,
            'channels' => ['in_app', 'sms'],
            'title' => 'Staff meeting',
            'message' => 'Meeting at 2 PM in staff room.',
            'message_ur' => 'دو بجے میٹنگ ہے۔',
        ])->assertOk()->assertSee('broadcast-estimate');

        $this->actingAs($accountant)->post($host.'/app/notification/broadcasts', [
            'roles' => ['class_teacher'],
            'branch_id' => $fixture->tenantA['branch1']->id,
            'channels' => ['in_app', 'sms'],
            'title' => 'Staff meeting',
            'message' => 'Meeting at 2 PM in staff room.',
            'reason' => 'Important schedule update for branch 1 teachers',
        ])->assertForbidden();

        // Principal has both create and publish.
        $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
        inTenant($fixture->orgA, static function (): void {
            NotificationProvider::factory()->driver('fake')->create();
        });

        $this->actingAs($principal)->post($host.'/app/notification/broadcasts', [
            'roles' => ['class_teacher'],
            'branch_id' => $fixture->tenantA['branch1']->id,
            'channels' => ['in_app', 'sms'],
            'title' => 'Staff meeting',
            'title_ur' => 'عملے کا اجلاس',
            'message' => 'Meeting at 2 PM in staff room.',
            'message_ur' => 'دو بجے اسٹاف روم میں اجلاس ہے۔',
            'reason' => 'Urgent branch 1 staff meeting announcement',
        ])->assertRedirect($host.'/app/notification/broadcasts/create');

        /** @var FakeSmsGateway $fakeSms */
        $fakeSms = app(FakeSmsGateway::class);
        expect($fakeSms->sentTo('+923001110001'))->toBeTrue()
            ->and($fakeSms->sentTo('+923001110002'))->toBeFalse();

        inTenant($fixture->orgA, static function () use ($teacherB1): void {
            $operation = BulkOperation::query()->where('operation_type', 'notification.broadcast')->firstOrFail();
            expect($operation->total_items)->toBe(1);
            assertAudited('notification.broadcast.published', $operation, 'Urgent branch 1 staff meeting announcement');

            $inApp = DatabaseNotification::query()
                ->where('organization_id', $teacherB1->organization_id)
                ->where('notifiable_id', $teacherB1->id)
                ->where('type', 'notification.broadcast')
                ->firstOrFail();

            expect($inApp->data['title'] ?? null)->toBe('عملے کا اجلاس');
        });
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('configures platform SMS fallback provider on SCR-PLT-016 for super admin only', function (): void {
    app(FakeDnsResolver::class)->set('platform-gw.example.test', ['93.184.216.34']);
    $platformHost = 'http://'.config('darsora.hosts.platform');
    $superAdmin = platformSuperAdmin();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->get($platformHost.'/platform/platform/health')
        ->assertOk()
        ->assertSee('platform-sms');

    $secret = 'platform-fallback-secret-token';
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->put($platformHost.'/platform/notification/platform-sms-provider', [
            'driver' => 'http',
            'sender' => 'DARSORA',
            'is_active' => '1',
            'rate_limit_per_minute' => 120,
            'credentials' => json_encode([
                'url' => 'https://platform-gw.example.test/send',
                'auth' => ['type' => 'bearer', 'token' => $secret],
            ], JSON_THROW_ON_ERROR),
        ])
        ->assertRedirect($platformHost.'/platform/platform/health#platform-sms');

    $setting = PlatformSetting::query()->where('setting_key', 'notification.platform_sms_provider')->firstOrFail();
    expect($setting->value['sender_id'] ?? null)->toBe('DARSORA');

    $audit = AuditLog::query()->where('action', 'notification.platform_sms_provider.updated')->latest('id')->firstOrFail();
    expect(json_encode($audit->new_values))->not->toContain($secret);

    // Health page never echoes credentials back.
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->get($platformHost.'/platform/platform/health')
        ->assertOk()
        ->assertSee('DARSORA')
        ->assertDontSee($secret);

    // Non-HTTP(S) URL schemes are rejected for platform SMS fallback.
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->put($platformHost.'/platform/notification/platform-sms-provider', [
            'driver' => 'http',
            'sender' => 'DARSORA',
            'is_active' => '1',
            'credentials' => json_encode(['url' => 'ftp://invalid.example.test/send'], JSON_THROW_ON_ERROR),
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('credentials');
});

it('rejects SSRF provider URLs with 422 and translated messages in en and ur on SCR-NTF-006/007 and SCR-PLT-016', function (string $locale, string $url, array $ips, string $expectedKey): void {
    $fixture = TwoTenantFixture::create();
    $hostA = 'http://'.$fixture->tenantA['domain']->domain;
    $platformHost = 'http://'.config('darsora.hosts.platform');
    app(FakeDnsResolver::class)->set('private.sms.test', $ips);

    $itAdminA = ActsAsRole::perform('it_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $itAdminA->forceFill(['locale' => $locale])->save();

    $superAdmin = platformSuperAdmin();
    $superAdmin->forceFill(['locale' => $locale])->save();

    $expectedMessage = (string) __($expectedKey, ['ports' => '443'], $locale);

    $this->actingAs($itAdminA)
        ->postJson($hostA.'/app/notification/providers?locale='.$locale, [
            'name' => 'Blocked Gateway',
            'driver' => 'http',
            'credentials' => json_encode(['url' => $url], JSON_THROW_ON_ERROR),
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.credentials.0', $expectedMessage);

    Tenancy::forget();
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($superAdmin)
        ->putJson($platformHost.'/platform/notification/platform-sms-provider?locale='.$locale, [
            'driver' => 'http',
            'is_active' => '1',
            'credentials' => json_encode(['url' => $url], JSON_THROW_ON_ERROR),
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.credentials.0', $expectedMessage);
})->with([
    'en http scheme' => ['en', 'http://private.sms.test/send', ['93.184.216.34'], 'core::errors.outbound_url_scheme_denied'],
    'ur http scheme' => ['ur', 'http://private.sms.test/send', ['93.184.216.34'], 'core::errors.outbound_url_scheme_denied'],
    'en metadata ip' => ['en', 'https://169.254.169.254/latest/meta-data/', [], 'core::errors.outbound_url_ip_literal'],
    'ur metadata ip' => ['ur', 'https://169.254.169.254/latest/meta-data/', [], 'core::errors.outbound_url_ip_literal'],
    'en private dns' => ['en', 'https://private.sms.test/send', ['10.0.0.5'], 'core::errors.outbound_url_reserved_ip'],
    'ur private dns' => ['ur', 'https://private.sms.test/send', ['10.0.0.5'], 'core::errors.outbound_url_reserved_ip'],
    'en non-443 port' => ['en', 'https://private.sms.test:8443/send', ['93.184.216.34'], 'core::errors.outbound_url_port_denied'],
]);
