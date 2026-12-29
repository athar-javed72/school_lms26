<?php

declare(strict_types=1);
use Illuminate\Support\Str;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeachingGroup;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Services\WorkflowResolver;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\ImportExport\Models\ImportJob;
use Modules\Notification\Models\NotificationProvider;
use Modules\Platform\Models\Plan;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TwoTenantFixture;

/**
 * SCR-IAM screens covered in P01.3 (DEC-241).
 *
 * @return list<array{
 *     id: string,
 *     route: string,
 *     permission: string|null,
 *     portal: string,
 *     release: string,
 *     method: string,
 *     route_params: callable(TwoTenantFixture): array<string, mixed>
 * }>
 */
return [
    [
        'id' => 'SCR-IAM-001',
        'route' => 'auth.login',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-002',
        'route' => 'auth.otp.request.show',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-003',
        'route' => 'auth.otp.verify.show',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-004',
        'route' => 'auth.password.request.show',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-005',
        'route' => 'auth.password.reset.show',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-006',
        'route' => 'auth.two_factor.challenge',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-008',
        'route' => 'app.identity.profile.show',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-009',
        'route' => 'app.identity.password.edit',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-010',
        'route' => 'app.identity.two_factor.edit',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-011',
        'route' => 'app.identity.sessions.index',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-002',
        'route' => 'auth.platform.login',
        'permission' => null,
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-012',
        'route' => 'app.identity.users.index',
        'permission' => 'identity.user.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-013',
        'route' => 'app.identity.users.create',
        'permission' => 'identity.user.create',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-014',
        'route' => 'app.identity.users.show',
        'permission' => 'identity.user.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'user' => User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-015',
        'route' => 'app.identity.users.manage',
        'permission' => 'identity.user.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'user' => User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-016',
        'route' => 'app.identity.users.deactivate',
        'permission' => 'identity.user.delete',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'user' => User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-018',
        'route' => 'app.identity.roles.index',
        'permission' => 'identity.role.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-019',
        'route' => 'app.identity.roles.edit',
        'permission' => 'identity.role.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'role' => Role::query()
                ->where('slug', 'vice_principal')
                ->value('uuid'),
        ],
    ],
    [
        'id' => 'SCR-IAM-020',
        'route' => 'app.identity.roles.create',
        'permission' => 'identity.role.create',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-021',
        'route' => 'app.identity.roles.reset',
        'permission' => 'identity.role.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'role' => Role::query()
                ->where('slug', 'vice_principal')
                ->value('uuid'),
        ],
    ],
    [
        'id' => 'SCR-IAM-022',
        'route' => 'app.identity.role_assignments.create',
        'permission' => 'identity.role_assignment.assign',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'user' => User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-023',
        'route' => 'app.identity.permission_overrides.index',
        'permission' => 'identity.permission_override.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-024',
        'route' => 'app.identity.effective_permissions.show',
        'permission' => 'identity.effective_permission.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'user' => User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-025',
        'route' => 'app.identity.sessions_admin.index',
        'permission' => 'identity.session.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-026',
        'route' => 'app.identity.trusted_devices.index',
        'permission' => 'identity.trusted_device.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-003',
        'route' => 'platform.platform.organizations.index',
        'permission' => 'platform.organization.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-004',
        'route' => 'platform.platform.organizations.show',
        'permission' => 'platform.organization.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => ['organization' => $fixture->orgA->uuid],
    ],
    [
        'id' => 'SCR-PLT-005',
        'route' => 'platform.platform.organizations.create',
        'permission' => 'platform.organization.create',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-006',
        'route' => 'platform.platform.organizations.state',
        'permission' => 'platform.organization.manage',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => ['organization' => $fixture->orgA->uuid],
    ],
    [
        'id' => 'SCR-PLT-007',
        'route' => 'platform.platform.organization_domains.index',
        'permission' => 'platform.organization.manage',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => ['organization' => $fixture->orgA->uuid],
    ],
    [
        'id' => 'SCR-PLT-008',
        'route' => 'platform.platform.module_entitlements.edit',
        'permission' => 'platform.module_entitlement.update',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => ['organization' => $fixture->orgA->uuid],
    ],
    [
        'id' => 'SCR-PLT-009',
        'route' => 'platform.platform.plans.index',
        'permission' => 'platform.plan.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-010',
        'route' => 'platform.platform.plans.edit',
        'permission' => 'platform.plan.update',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static function (): array {
            $plan = Plan::query()->first() ?? Plan::query()->create([
                'code' => 'coverage',
                'name' => 'Coverage',
                'currency' => 'PKR',
                'is_public' => true,
                'is_active' => true,
            ]);

            return ['plan' => $plan->getKey()];
        },
    ],
    [
        'id' => 'SCR-PLT-011',
        'route' => 'platform.platform.usage.index',
        'permission' => 'platform.usage.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-012',
        'route' => 'platform.platform.support_access.index',
        'permission' => 'platform.support_access.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-013',
        'route' => 'platform.platform.support_access.create',
        'permission' => 'platform.support_access.create',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-014',
        'route' => 'platform.platform.support_access.impersonate',
        'permission' => 'platform.support_access.impersonate',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-015',
        'route' => 'platform.platform.announcements.index',
        'permission' => 'platform.announcement.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-016',
        'route' => 'platform.platform.health.show',
        'permission' => 'platform.organization.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-017',
        'route' => 'app.platform.support_access_grants.index',
        'permission' => 'platform.support_access.approve',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-018',
        'route' => 'platform.identity.platform_users.index',
        'permission' => 'platform.organization.manage',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-001',
        'route' => 'app.organization.onboarding.show',
        'permission' => 'organization.onboarding.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-002',
        'route' => 'app.organization.profile.show',
        'permission' => 'organization.profile.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-003',
        'route' => 'app.organization.structure.show',
        'permission' => 'organization.institution.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-004',
        'route' => 'app.organization.institutions.index',
        'permission' => 'organization.institution.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-005',
        'route' => 'app.organization.branches.index',
        'permission' => 'organization.branch.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-006',
        'route' => 'app.organization.branches.edit',
        'permission' => 'organization.branch.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => ['branch' => $fixture->tenantA['branch1']->uuid],
    ],
    [
        'id' => 'SCR-ORG-007',
        'route' => 'app.organization.branches.deactivate',
        'permission' => 'organization.branch.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => ['branch' => $fixture->tenantA['branch1']->uuid],
    ],
    [
        'id' => 'SCR-ORG-008',
        'route' => 'app.organization.bank_accounts.index',
        'permission' => 'organization.bank_account.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-009',
        'route' => 'app.organization.departments.index',
        'permission' => 'organization.department.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-010',
        'route' => 'app.organization.shifts.index',
        'permission' => 'organization.shift.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ORG-011',
        'route' => 'app.organization.rooms.index',
        'permission' => 'organization.room.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-SET-001',
        'route' => 'app.settings.settings.index',
        'permission' => 'settings.setting.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-SET-002',
        'route' => 'app.settings.settings.edit',
        'permission' => 'settings.setting.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => ['category' => 'security'],
    ],
    [
        'id' => 'SCR-SET-003',
        'route' => 'app.settings.branding.edit',
        'permission' => 'settings.branding.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-SET-004',
        'route' => 'app.settings.language.edit',
        'permission' => 'settings.language.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-SET-005',
        'route' => 'app.settings.terminology.index',
        'permission' => 'settings.terminology.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-SET-006',
        'route' => 'app.core.numbering.edit',
        'permission' => 'core.numbering.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-CORE-001',
        'route' => 'app.core.period_locks.index',
        'permission' => 'core.period_lock.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-CORE-002',
        'route' => 'app.core.period_locks.store',
        'permission' => 'core.period_lock.lock',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-CORE-004',
        'route' => 'app.core.bulk_operations.show',
        'permission' => 'core.bulk_operation.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (): array => [
            'bulkOperation' => BulkOperation::factory()->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-CORE-005',
        'route' => 'app.core.bulk_operations.index',
        'permission' => 'core.bulk_operation.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-AUD-001',
        'route' => 'app.audit.logs.index',
        'permission' => 'audit.log.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-AUD-002',
        'route' => 'app.audit.logs.show',
        'permission' => 'audit.log.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'log' => AuditLog::query()->create([
                'uuid' => (string) Str::ulid(),
                'organization_id' => $fixture->orgA->id,
                'action' => 'settings.setting.updated',
                'module' => 'settings',
                'old_values' => ['cnic' => '***'],
                'new_values' => ['cnic' => '***'],
                'created_at' => now(),
            ])->uuid,
        ],
    ],
    [
        'id' => 'SCR-AUD-003',
        'route' => 'app.audit.record_history.show',
        'permission' => 'audit.record_history.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'type' => 'branch',
            'record' => $fixture->tenantA['branch1']->uuid,
        ],
    ],
    [
        'id' => 'SCR-AUD-004',
        'route' => 'app.audit.login_history.index',
        'permission' => 'audit.login_history.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-001',
        'route' => 'platform.home',
        'permission' => 'platform.organization.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-PLT-019',
        'route' => 'platform.audit.logs.index',
        'permission' => 'platform.audit.view',
        'portal' => 'platform',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-APR-001',
        'route' => 'app.approval.inbox.index',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-APR-002',
        'route' => 'app.approval.requests.show',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static function (TwoTenantFixture $fixture): array {
            $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
            ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
            RegistersTestApprovalType::register();
            ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
            $request = app(SubmitApprovalRequest::class)->execute(
                requester: $admin,
                requestType: 'test_approval',
                payload: ['note' => 'Screen coverage'],
                title: 'Coverage',
                branchId: $fixture->tenantA['branch1']->id,
            );

            return ['request' => $request->uuid];
        },
    ],
    [
        'id' => 'SCR-APR-003',
        'route' => 'app.approval.my_requests.index',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-APR-004',
        'route' => 'app.approval.requests.index',
        'permission' => 'approval.request.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-APR-005',
        'route' => 'app.approval.requests.bulk_approve',
        'permission' => 'approval.request.approve',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-APR-006',
        'route' => 'app.approval.workflows.index',
        'permission' => 'approval.workflow.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-APR-007',
        'route' => 'app.approval.workflows.edit',
        'permission' => 'approval.workflow.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static function (TwoTenantFixture $fixture): array {
            RegistersTestApprovalType::register();
            $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
            ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
            $workflow = app(WorkflowResolver::class)
                ->resolve('test_approval', null);

            return ['workflow' => $workflow->uuid];
        },
    ],
    [
        'id' => 'SCR-APR-008',
        'route' => 'app.approval.delegations.index',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-CORE-003',
        'route' => 'app.approval.period_unlock_requests.store',
        'permission' => 'core.period_lock.lock',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-001',
        'route' => 'app.notification.notifications.index',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-002',
        'route' => 'app.notification.preferences.edit',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-003',
        'route' => 'app.notification.templates.index',
        'permission' => 'notification.template.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-004',
        'route' => 'app.notification.templates.edit',
        'permission' => 'notification.template.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => ['event' => 'identity.otp_code', 'channel' => 'sms'],
    ],
    [
        'id' => 'SCR-NTF-005',
        'route' => 'app.notification.rules.index',
        'permission' => 'notification.rule.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-006',
        'route' => 'app.notification.providers.index',
        'permission' => 'notification.provider.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-007',
        'route' => 'app.notification.providers.test',
        'permission' => 'notification.provider.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (): array => [
            'provider' => NotificationProvider::factory()->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-NTF-008',
        'route' => 'app.notification.delivery_logs.index',
        'permission' => 'notification.delivery_log.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-NTF-009',
        'route' => 'app.notification.broadcasts.create',
        'permission' => 'notification.broadcast.create',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-017',
        'route' => 'app.import_export.import_jobs.create',
        'permission' => 'identity.user.import',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => ['type' => 'users'],
    ],
    [
        'id' => 'SCR-AUD-005',
        'route' => 'app.audit.logs.export.show',
        'permission' => 'audit.log.export',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IMX-001',
        'route' => 'app.import_export.import_jobs.index',
        'permission' => 'import_export.history.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IMX-002',
        'route' => 'app.import_export.import_jobs.create',
        'permission' => 'identity.user.import',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IMX-003',
        'route' => 'app.import_export.import_jobs.show',
        'permission' => 'import_export.history.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'import_job' => ImportJob::factory()->create([
                'user_id' => User::factory()->inOrganization($fixture->orgA)->create()->id,
            ])->uuid,
        ],
    ],
    [
        'id' => 'SCR-IMX-004',
        'route' => 'app.import_export.mappings.index',
        'permission' => 'identity.user.import',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IMX-005',
        'route' => 'app.import_export.export_jobs.index',
        'permission' => null,
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-DOC-001',
        'route' => 'app.document.templates.index',
        'permission' => 'document.template.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-DOC-002',
        'route' => 'app.document.templates.edit',
        'permission' => 'document.template.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (): array => [
            'template' => DocumentTemplate::factory()->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-DOC-004',
        'route' => 'app.document.issued.index',
        'permission' => 'document.issued.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-DOC-005',
        'route' => 'app.document.issued.manage',
        'permission' => 'document.issued.issue',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'issued_document' => inBranch(
                $fixture->orgA,
                $fixture->tenantA['branch1'],
                static fn (): IssuedDocument => IssuedDocument::factory()->create([
                    'subject_type' => 'user',
                    'subject_id' => User::factory()->inOrganization($fixture->orgA)->create()->id,
                ]),
            )->uuid,
        ],
    ],
    [
        'id' => 'SCR-ACD-001',
        'route' => 'app.academic.sessions.index',
        'permission' => 'academic.session.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-002',
        'route' => 'app.academic.sessions.edit',
        'permission' => 'academic.session.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'session' => AcademicSession::factory()->create([
                'institution_id' => $fixture->tenantA['institution']->id,
                'track' => AcademicTrack::National,
            ])->uuid,
        ],
    ],
    [
        'id' => 'SCR-ACD-004',
        'route' => 'app.academic.sessions.activate',
        'permission' => 'academic.session.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'session' => AcademicSession::factory()->create([
                'institution_id' => $fixture->tenantA['institution']->id,
                'track' => AcademicTrack::Cambridge,
            ])->uuid,
        ],
    ],
    [
        'id' => 'SCR-ACD-006',
        'route' => 'app.academic.education_levels.index',
        'permission' => 'academic.education_level.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-007',
        'route' => 'app.academic.study_groups.index',
        'permission' => 'academic.study_group.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-008',
        'route' => 'app.academic.subjects.index',
        'permission' => 'academic.subject.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-003',
        'route' => 'app.academic.sessions.wizard',
        'permission' => 'academic.session.create',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-005',
        'route' => 'app.academic.sessions.close',
        'permission' => 'academic.session.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (TwoTenantFixture $fixture): array => [
            'session' => AcademicSession::factory()->create([
                'institution_id' => $fixture->tenantA['institution']->id,
                'track' => AcademicTrack::National,
                'status' => SessionStatus::Closing,
            ])->uuid,
        ],
    ],
    [
        'id' => 'SCR-ACD-009',
        'route' => 'app.academic.classes.index',
        'permission' => 'academic.class.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-010',
        'route' => 'app.academic.classes.show',
        'permission' => 'academic.class.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static function (TwoTenantFixture $fixture): array {
            $inst = $fixture->tenantA['institution'];
            $branch = $fixture->tenantA['branch1'];
            $prevBranch = Tenancy::current()->activeBranchId;
            Tenancy::current()->activeBranchId = (int) $branch->id;
            try {
                $session = AcademicSession::query()
                    ->where('institution_id', $inst->id)
                    ->where('track', AcademicTrack::National->value)
                    ->where('status', SessionStatus::Active->value)
                    ->first()
                    ?? AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'status' => SessionStatus::Active]);
                $level = EducationLevel::factory()->create(['institution_id' => $inst->id]);
                $group = StudyGroup::factory()->create(['institution_id' => $inst->id]);
                $class = AcademicClass::factory()->create([
                    'academic_session_id' => $session->id,
                    'education_level_id' => $level->id,
                    'study_group_id' => $group->id,
                ]);
            } finally {
                Tenancy::current()->activeBranchId = $prevBranch;
            }

            return ['academicClass' => $class->uuid];
        },
    ],
    [
        'id' => 'SCR-ACD-011',
        'route' => 'app.academic.sections.index',
        'permission' => 'academic.section.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-012',
        'route' => 'app.academic.class_subjects.edit',
        'permission' => 'academic.class_subject.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static function (TwoTenantFixture $fixture): array {
            $inst = $fixture->tenantA['institution'];
            $branch = $fixture->tenantA['branch1'];
            $prevBranch = Tenancy::current()->activeBranchId;
            Tenancy::current()->activeBranchId = (int) $branch->id;
            try {
                $session = AcademicSession::query()
                    ->where('institution_id', $inst->id)
                    ->where('track', AcademicTrack::National->value)
                    ->where('status', SessionStatus::Active->value)
                    ->first()
                    ?? AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'status' => SessionStatus::Active]);
                $level = EducationLevel::factory()->create(['institution_id' => $inst->id]);
                $group = StudyGroup::factory()->create(['institution_id' => $inst->id]);
                $class = AcademicClass::factory()->create([
                    'academic_session_id' => $session->id,
                    'education_level_id' => $level->id,
                    'study_group_id' => $group->id,
                ]);
            } finally {
                Tenancy::current()->activeBranchId = $prevBranch;
            }

            return ['academicClass' => $class->uuid];
        },
    ],
    [
        'id' => 'SCR-ACD-015',
        'route' => 'app.academic.teaching_groups.index',
        'permission' => 'academic.teaching_group.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-ACD-016',
        'route' => 'app.academic.teaching_groups.show',
        'permission' => 'academic.teaching_group.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static function (TwoTenantFixture $fixture): array {
            $inst = $fixture->tenantA['institution'];
            $branch = $fixture->tenantA['branch1'];
            $prevBranch = Tenancy::current()->activeBranchId;
            Tenancy::current()->activeBranchId = (int) $branch->id;
            try {
                $session = AcademicSession::query()
                    ->where('institution_id', $inst->id)
                    ->where('track', AcademicTrack::National->value)
                    ->where('status', SessionStatus::Active->value)
                    ->first()
                    ?? AcademicSession::factory()->create(['institution_id' => $inst->id, 'track' => AcademicTrack::National, 'status' => SessionStatus::Active]);
                $level = EducationLevel::factory()->create(['institution_id' => $inst->id]);
                $group = StudyGroup::factory()->create(['institution_id' => $inst->id]);
                $subject = Subject::factory()->create(['institution_id' => $inst->id]);
                $class = AcademicClass::factory()->create([
                    'academic_session_id' => $session->id,
                    'education_level_id' => $level->id,
                    'study_group_id' => $group->id,
                ]);
                $tg = TeachingGroup::factory()->create([
                    'academic_class_id' => $class->id,
                    'academic_session_id' => $session->id,
                    'subject_id' => $subject->id,
                ]);
            } finally {
                Tenancy::current()->activeBranchId = $prevBranch;
            }

            return ['teachingGroup' => $tg->uuid];
        },
    ],
];
