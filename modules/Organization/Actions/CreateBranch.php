<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\PlanLimitChecker;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\TenantContext;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Events\BranchCreated;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

final class CreateBranch
{
    public function __construct(
        private readonly PlanLimitChecker $limits,
        private readonly AuditRecorder $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  list<string>  $wings
     */
    public function execute(
        Institution $institution,
        string $code,
        string $name,
        ?string $nameUr,
        ?string $address,
        ?string $city,
        ?string $phone,
        array $wings,
    ): Branch {
        $this->limits->assertCanCreateBranch((int) $institution->organization_id);

        $branch = Branch::query()->create([
            'institution_id' => $institution->id,
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'address' => $address,
            'city' => $city,
            'phone' => $phone,
            'available_wings' => $wings === [] ? ['combined'] : $wings,
            'status' => BranchStatus::Active,
        ]);

        if (! in_array((int) $branch->id, $this->context->allowedBranchIds, true)) {
            $this->context->allowedBranchIds[] = (int) $branch->id;
        }

        $this->audit->record(new AuditEntry(
            action: 'organization.branch.created',
            module: 'organization',
            auditableType: 'branch',
            auditableId: (int) $branch->id,
            auditableUuid: $branch->uuid,
            newValues: [
                'code' => $code,
                'name' => $name,
                'institution_id' => $institution->id,
            ],
        ));

        event(new BranchCreated((int) $branch->id, $branch->uuid, (int) $branch->organization_id));

        return $branch;
    }
}
