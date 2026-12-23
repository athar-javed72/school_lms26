<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Events\SupportAccessRequested;
use Modules\Platform\Models\SupportAccessGrant;
use Modules\Platform\Services\PlatformAuditor;

final class RequestSupportAccess
{
    public const MAX_HOURS = 8;

    public function __construct(
        private readonly PlatformAuditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $requesterId,
        string $targetEmail,
        int $durationHours,
        string $reason,
    ): SupportAccessGrant {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw new DomainRuleViolation(
                errorCode: 'platform.reason_required',
                translationKey: 'platform::errors.reason_required',
            );
        }

        if ($durationHours < 1 || $durationHours > self::MAX_HOURS) {
            throw new DomainRuleViolation(
                errorCode: 'platform.support_duration_invalid',
                translationKey: 'platform::errors.support_duration_invalid',
            );
        }

        $target = User::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('email', mb_strtolower(trim($targetEmail)))
            ->first();

        if (! $target instanceof User) {
            throw new DomainRuleViolation(
                errorCode: 'platform.support_target_not_found',
                translationKey: 'platform::errors.support_target_not_found',
            );
        }

        $grant = SupportAccessGrant::query()->create([
            'organization_id' => $organizationId,
            'requested_by' => $requesterId,
            'target_user_id' => $target->id,
            'status' => SupportAccessStatus::Requested,
            'reason' => $reason,
            'requested_at' => CarbonImmutable::now(),
            'expires_at' => CarbonImmutable::now()->addHours($durationHours),
        ]);

        $this->auditor->record(
            action: 'platform.support_access.requested',
            auditableType: 'support_access_grant',
            auditableId: (int) $grant->id,
            auditableUuid: $grant->uuid,
            oldValues: null,
            newValues: [
                'organization_id' => $organizationId,
                'target_user_id' => $target->id,
                'expires_at' => $grant->expires_at?->toIso8601String(),
            ],
            reason: $reason,
        );

        event(new SupportAccessRequested(
            grantId: (int) $grant->id,
            organizationId: $organizationId,
            targetUserId: (int) $target->id,
            durationHours: $durationHours,
        ));

        return $grant;
    }
}
