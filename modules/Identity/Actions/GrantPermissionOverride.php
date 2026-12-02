<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\SubsetRuleChecker;

final class GrantPermissionOverride
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly SeparationOfDuties $separationOfDuties,
        private readonly SubsetRuleChecker $subsetRuleChecker,
        private readonly PermissionCache $permissionCache,
    ) {}

    public function execute(
        User $actor,
        User $target,
        Permission $permission,
        PermissionOverrideEffect $effect,
        ScopeType $scopeType,
        ?int $scopeId,
        ?VisibilityLevel $visibility,
        string $reason,
        ?CarbonImmutable $expiresAt = null,
    ): UserPermissionOverride {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use (
            $actor,
            $target,
            $permission,
            $effect,
            $scopeType,
            $scopeId,
            $visibility,
            $reason,
            $expiresAt,
        ): UserPermissionOverride {
            $this->separationOfDuties->assert('SOD-07', $actor, [
                'target_user_id' => $target->id,
            ]);

            $this->subsetRuleChecker->assertAssignerScope($actor, $scopeType, $scopeId);

            if ($effect === PermissionOverrideEffect::Grant) {
                $this->subsetRuleChecker->assertCanGrantOverride(
                    $actor,
                    $permission,
                    $scopeType,
                    $scopeId,
                    $visibility,
                );
            }

            $organizationId = (int) $target->organization_id;

            $override = UserPermissionOverride::query()->create([
                'organization_id' => $organizationId,
                'user_id' => $target->id,
                'permission_id' => $permission->id,
                'effect' => $effect,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'visibility' => $visibility,
                'reason' => $reason,
                'expires_at' => $expiresAt,
                'granted_by' => $actor->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->permissionCache->bumpUserVersion((int) $target->id);

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.permission_override.granted',
                module: 'identity',
                auditableType: 'user_permission_override',
                auditableId: (int) $override->id,
                auditableUuid: $override->uuid,
                oldValues: null,
                newValues: [
                    'user_id' => $target->id,
                    'permission_id' => $permission->id,
                    'permission_key' => $permission->key,
                    'effect' => $effect->value,
                    'scope_type' => $scopeType->value,
                    'scope_id' => $scopeId,
                    'visibility' => $visibility?->value,
                    'expires_at' => $expiresAt?->format('Y-m-d H:i:s'),
                ],
                reason: $reason,
                metadata: [
                    'organization_id' => $organizationId,
                    'target_user_id' => $target->id,
                ],
            ));

            PermissionsChanged::dispatch($organizationId, (int) $target->id);

            return $override;
        });
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if (mb_strlen($trimmed) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'identity.reason_required',
                translationKey: 'identity::errors.reason_required',
            );
        }

        return $trimmed;
    }
}