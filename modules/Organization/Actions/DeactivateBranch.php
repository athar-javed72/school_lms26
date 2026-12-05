<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Events\BranchDeactivated;
use Modules\Organization\Models\Branch;
use Modules\Organization\Support\BranchDeactivationRegistry;

final class DeactivateBranch
{
    public function __construct(
        private readonly BranchDeactivationRegistry $checks,
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(Branch $branch, string $reason): Branch
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'organization.reason_required',
                translationKey: 'organization::errors.reason_required',
            );
        }

        $blocking = $this->checks->blockingReason($branch);
        if ($blocking !== null) {
            throw new DomainRuleViolation(
                errorCode: 'organization.branch_deactivation_blocked',
                translationKey: $blocking,
            );
        }

        $branch->forceFill([
            'status' => BranchStatus::Inactive,
            'deactivated_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'organization.branch.deactivated',
            module: 'organization',
            auditableType: 'branch',
            auditableId: (int) $branch->id,
            auditableUuid: $branch->uuid,
            oldValues: ['status' => BranchStatus::Active->value],
            newValues: ['status' => BranchStatus::Inactive->value],
            reason: $reason,
        ));

        event(new BranchDeactivated((int) $branch->id, $branch->uuid, (int) $branch->organization_id));

        return $branch;
    }
}
