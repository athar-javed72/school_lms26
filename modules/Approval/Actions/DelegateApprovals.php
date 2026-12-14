<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Carbon\CarbonImmutable;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class DelegateApprovals
{
    /**
     * @param  list<string>|null  $requestTypes
     */
    public function execute(
        User $delegator,
        User $delegate,
        CarbonImmutable $startsOn,
        CarbonImmutable $endsOn,
        string $reason,
        ?array $requestTypes = null,
    ): ApprovalDelegation {
        if ((int) $delegator->id === (int) $delegate->id) {
            throw new DomainRuleViolation(
                errorCode: 'approval.delegate_self',
                translationKey: 'approval::errors.delegate_self',
            );
        }

        if ($endsOn->lt($startsOn)) {
            throw new DomainRuleViolation(
                errorCode: 'approval.delegation_dates',
                translationKey: 'approval::errors.delegation_dates',
            );
        }

        if (trim($reason) === '') {
            throw new DomainRuleViolation(
                errorCode: 'approval.delegation_reason_required',
                translationKey: 'approval::errors.delegation_reason_required',
            );
        }

        /** @var ApprovalDelegation $delegation */
        $delegation = ApprovalDelegation::query()->create([
            'delegator_user_id' => $delegator->id,
            'delegate_user_id' => $delegate->id,
            'request_types' => $requestTypes,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'reason' => $reason,
            'created_by' => $delegator->id,
            'updated_by' => $delegator->id,
        ]);

        return $delegation;
    }
}
