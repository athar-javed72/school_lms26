<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Models\SupportAccessGrant;

final class RejectSupportAccess
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(SupportAccessGrant $grant, string $reason): SupportAccessGrant
    {
        $reason = trim($reason);
        if ($grant->status !== SupportAccessStatus::Requested) {
            throw new DomainRuleViolation(
                errorCode: 'platform.support_not_pending',
                translationKey: 'platform::errors.support_not_pending',
            );
        }

        if (mb_strlen($reason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'platform.reason_required',
                translationKey: 'platform::errors.reason_required',
            );
        }

        $grant->forceFill([
            'status' => SupportAccessStatus::Rejected,
            'reason' => mb_substr($reason, 0, 500),
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'platform.support_access.rejected',
            module: 'platform',
            auditableType: 'support_access_grant',
            auditableId: (int) $grant->id,
            auditableUuid: $grant->uuid,
            oldValues: ['status' => SupportAccessStatus::Requested->value],
            newValues: ['status' => SupportAccessStatus::Rejected->value],
            reason: $reason,
        ));

        return $grant;
    }
}
