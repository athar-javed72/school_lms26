<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Illuminate\Support\Facades\Auth;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Tenancy\TenantContext;
use Modules\Platform\Events\ImpersonationEnded;
use Modules\Platform\Models\SupportAccessGrant;

final class EndImpersonation
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly LoginEventRecorder $loginEvents,
        private readonly TenantContext $context,
    ) {}

    public function execute(int $grantId, int $impersonatorId, int $targetUserId): void
    {
        $grant = SupportAccessGrant::query()->find($grantId);

        $this->context->impersonatorId = $impersonatorId;
        $this->context->userId = $targetUserId;

        $this->audit->record(new AuditEntry(
            action: 'platform.impersonation.ended',
            module: 'platform',
            auditableType: 'support_access_grant',
            auditableId: $grant instanceof SupportAccessGrant ? (int) $grant->id : $grantId,
            auditableUuid: $grant instanceof SupportAccessGrant ? $grant->uuid : null,
            oldValues: null,
            newValues: [
                'impersonator_id' => $impersonatorId,
                'target_user_id' => $targetUserId,
            ],
            reason: $grant instanceof SupportAccessGrant ? $grant->reason : null,
        ));

        $this->loginEvents->record(new LoginEventEntry(
            event: LoginEventType::ImpersonationEnded,
            organizationId: $this->context->organizationId,
            userId: $targetUserId,
            portal: 'app',
        ));

        event(new ImpersonationEnded(
            grantId: $grantId,
            impersonatorId: $impersonatorId,
            targetUserId: $targetUserId,
        ));

        Auth::logout();
    }
}
