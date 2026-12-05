<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Platform\Models\OrganizationModule;
use Modules\Platform\Services\EntitlementService;
use Modules\Platform\Services\PlatformAuditor;

final class OverrideModuleEntitlement
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly PlatformAuditor $auditor,
    ) {}

    /**
     * @return list<string> dependency module keys the caller should review
     */
    public function execute(
        int $organizationId,
        int $actorId,
        string $moduleKey,
        bool $isEnabled,
        ?string $endsOn,
        string $reason,
    ): array {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'platform.reason_required',
                translationKey: 'platform::errors.reason_required',
            );
        }

        /** @var array<string, array{tier?: string}> $manifest */
        $manifest = config('modules', []);
        if (! isset($manifest[$moduleKey])) {
            throw new DomainRuleViolation(
                errorCode: 'platform.module_unknown',
                translationKey: 'platform::errors.module_unknown',
            );
        }

        if (($manifest[$moduleKey]['tier'] ?? null) === 'core') {
            throw new DomainRuleViolation(
                errorCode: 'platform.core_module_locked',
                translationKey: 'platform::errors.core_module_locked',
            );
        }

        $override = OrganizationModule::query()->updateOrCreate(
            [
                'organization_id' => $organizationId,
                'module_key' => $moduleKey,
            ],
            [
                'is_enabled' => $isEnabled,
                'starts_on' => CarbonImmutable::today()->toDateString(),
                'ends_on' => $endsOn,
                'reason' => mb_substr($reason, 0, 255),
                'granted_by' => $actorId,
            ],
        );

        $this->entitlements->forget($organizationId);

        $this->auditor->record(
            action: 'platform.module_entitlement.overridden',
            auditableType: 'organization_module',
            auditableId: (int) $override->id,
            auditableUuid: null,
            oldValues: null,
            newValues: [
                'organization_id' => $organizationId,
                'module_key' => $moduleKey,
                'is_enabled' => $isEnabled,
                'ends_on' => $endsOn,
            ],
            reason: $reason,
        );

        return $this->entitlements->dependencyWarnings($moduleKey, $isEnabled);
    }
}
