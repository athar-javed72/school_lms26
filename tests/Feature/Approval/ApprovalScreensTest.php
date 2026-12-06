<?php

declare(strict_types=1);

use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalWorkflow;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    RegistersTestApprovalType::register();
});

it('renders approval screens for authorized users', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Screen test'],
        title: 'Screen',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $workflow = ApprovalWorkflow::query()->where('request_type', 'test_approval')->where('is_active', true)->firstOrFail();

    $this->get($host.'/app/approval/inbox')->assertOk();
    $this->get($host.'/app/approval/my-requests')->assertOk();
    $this->get($host.'/app/approval/requests')->assertOk();
    $this->get($host.'/app/approval/requests/'.$request->uuid)->assertOk();
    $this->get($host.'/app/approval/workflows')->assertOk();
    $this->get($host.'/app/approval/workflows/'.$workflow->uuid.'/edit')->assertOk();
    $this->get($host.'/app/approval/delegations')->assertOk();
});

it('returns 404 for cross-tenant approval request', function (): void {
    $fixture = TwoTenantFixture::create();
    $adminA = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $adminA);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $adminA,
        requestType: 'test_approval',
        payload: ['note' => 'Tenant A'],
        title: 'A',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $hostB = 'http://'.$fixture->tenantB['domain']->domain;
    ActsAsRole::perform('org_admin', $fixture->orgB, $fixture->tenantB['branch1']);
    $this->get($hostB.'/app/approval/requests/'.$request->uuid)->assertNotFound();
});
