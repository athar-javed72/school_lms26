<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Events\TenantStateChanged;
use Modules\Platform\Services\PlatformAuditor;

final class ChangeTenantState
{
    public function __construct(
        private readonly PlatformAuditor $auditor,
    ) {}

    public function execute(Organization $organization, OrganizationStatus $status, string $reason): Organization
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'platform.reason_required',
                translationKey: 'platform::errors.reason_required',
            );
        }

        $from = $organization->status;
        if ($from === $status) {
            return $organization;
        }

        $now = CarbonImmutable::now();
        $organization->forceFill([
            'status' => $status,
            'suspended_at' => $status === OrganizationStatus::Suspended ? $now : $organization->suspended_at,
            'archived_at' => $status === OrganizationStatus::Archived ? $now : $organization->archived_at,
            'trial_ends_at' => $status === OrganizationStatus::Trial
                ? ($organization->trial_ends_at ?? $now->addDays(14))
                : $organization->trial_ends_at,
        ])->save();

        $this->auditor->record(
            action: 'platform.organization.state_changed',
            auditableType: 'organization',
            auditableId: (int) $organization->id,
            auditableUuid: $organization->uuid,
            oldValues: ['status' => $from->value],
            newValues: ['status' => $status->value],
            reason: $reason,
        );

        event(new TenantStateChanged((int) $organization->id, $from->value, $status->value));

        return $organization;
    }
}
