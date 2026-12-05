<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Events\SupportAccessGranted;
use Modules\Platform\Models\SupportAccessGrant;

final class ApproveSupportAccess
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(SupportAccessGrant $grant, int $ownerUserId): SupportAccessGrant
    {
        if ($grant->status !== SupportAccessStatus::Requested) {
            throw new DomainRuleViolation(
                errorCode: 'platform.support_not_pending',
                translationKey: 'platform::errors.support_not_pending',
            );
        }

        if ($grant->expires_at !== null && $grant->expires_at->isPast()) {
            $grant->forceFill(['status' => SupportAccessStatus::Expired])->save();

            throw new DomainRuleViolation(
                errorCode: 'platform.support_expired',
                translationKey: 'platform::errors.support_expired',
            );
        }

        $grant->forceFill([
            'status' => SupportAccessStatus::Granted,
            'granted_by' => $ownerUserId,
            'granted_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'platform.support_access.approved',
            module: 'platform',
            auditableType: 'support_access_grant',
            auditableId: (int) $grant->id,
            auditableUuid: $grant->uuid,
            oldValues: ['status' => SupportAccessStatus::Requested->value],
            newValues: ['status' => SupportAccessStatus::Granted->value, 'granted_by' => $ownerUserId],
            reason: $grant->reason,
        ));

        event(new SupportAccessGranted((int) $grant->id, (int) $grant->organization_id));

        return $grant;
    }
}
