<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Models\SupportAccessGrant;

final class RevokeSupportAccess
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(SupportAccessGrant $grant, string $reason): SupportAccessGrant
    {
        $reason = trim($reason);
        if (! in_array($grant->status, [SupportAccessStatus::Requested, SupportAccessStatus::Granted], true)) {
            throw new DomainRuleViolation(
                errorCode: 'platform.support_not_revocable',
                translationKey: 'platform::errors.support_not_revocable',
            );
        }

        $previous = $grant->status;
        $grant->forceFill([
            'status' => SupportAccessStatus::Revoked,
            'revoked_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'platform.support_access.revoked',
            module: 'platform',
            auditableType: 'support_access_grant',
            auditableId: (int) $grant->id,
            auditableUuid: $grant->uuid,
            oldValues: ['status' => $previous->value],
            newValues: ['status' => SupportAccessStatus::Revoked->value],
            reason: $reason !== '' ? $reason : $grant->reason,
        ));

        return $grant;
    }
}
