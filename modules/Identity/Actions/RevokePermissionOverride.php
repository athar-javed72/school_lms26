<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Services\PermissionCache;

final class RevokePermissionOverride
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly PermissionCache $permissionCache,
    ) {}

    public function execute(User $actor, User $target, UserPermissionOverride $override, ?string $reason = null): UserPermissionOverride
    {
        return DB::transaction(function () use ($actor, $target, $override, $reason): UserPermissionOverride {
            if ((int) $override->user_id !== (int) $target->id) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.invalid_scope',
                    translationKey: 'identity::errors.invalid_scope',
                );
            }

            if ($override->revoked_at !== null) {
                return $override;
            }

            $oldValues = [
                'revoked_at' => null,
                'revoked_by' => null,
            ];

            $now = CarbonImmutable::now();
            $override->revoked_at = $now;
            $override->revoked_by = $actor->id;
            $override->updated_by = $actor->id;
            $override->save();

            $this->permissionCache->bumpUserVersion((int) $target->id);

            $override->loadMissing('permission');

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.permission_override.revoked',
                module: 'identity',
                auditableType: 'user_permission_override',
                auditableId: (int) $override->id,
                auditableUuid: $override->uuid,
                oldValues: $oldValues,
                newValues: [
                    'revoked_at' => $now->format('Y-m-d H:i:s'),
                    'revoked_by' => $actor->id,
                ],
                reason: $reason,
                metadata: [
                    'organization_id' => $override->organization_id,
                    'target_user_id' => $target->id,
                    'permission_key' => $override->permission?->key,
                ],
            ));

            PermissionsChanged::dispatch((int) $override->organization_id, (int) $target->id);

            return $override->fresh() ?? $override;
        });
    }
}
