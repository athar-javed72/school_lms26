<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Models\SupportAccessGrant;
use Modules\Platform\Services\ImpersonationToken;
use Modules\Platform\Services\PlatformAuditor;

final class StartImpersonation
{
    public function __construct(
        private readonly ImpersonationToken $tokens,
        private readonly PlatformAuditor $auditor,
        private readonly LoginEventRecorder $loginEvents,
    ) {}

    public function execute(SupportAccessGrant $grant, int $impersonatorId): string
    {
        if ($grant->status === SupportAccessStatus::Granted && $grant->expires_at !== null && $grant->expires_at->isPast()) {
            $grant->forceFill(['status' => SupportAccessStatus::Expired])->save();
        }

        if (! $grant->isActive() || (int) $grant->requested_by !== $impersonatorId) {
            throw new DomainRuleViolation(
                errorCode: 'platform.support_grant_required',
                translationKey: 'platform::errors.support_grant_required',
            );
        }

        $url = $this->tokens->issue($grant, $impersonatorId);

        $this->auditor->record(
            action: 'platform.impersonation.started',
            auditableType: 'support_access_grant',
            auditableId: (int) $grant->id,
            auditableUuid: $grant->uuid,
            oldValues: null,
            newValues: [
                'organization_id' => $grant->organization_id,
                'target_user_id' => $grant->target_user_id,
                'impersonator_id' => $impersonatorId,
            ],
            reason: $grant->reason,
        );

        $this->loginEvents->record(new LoginEventEntry(
            event: LoginEventType::ImpersonationStarted,
            organizationId: (int) $grant->organization_id,
            userId: (int) $grant->target_user_id,
            identifier: null,
            portal: 'app',
        ));

        return $url;
    }
}
