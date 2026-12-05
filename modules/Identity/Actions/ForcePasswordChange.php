<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Identity\Models\User;
use Modules\Identity\Services\ApplyPasswordChangeSideEffects;

final class ForcePasswordChange
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly ApplyPasswordChangeSideEffects $passwordChangeSideEffects,
        private readonly ImpersonationGuard $impersonation,
    ) {}

    public function execute(User $target, ?string $reason = null): User
    {
        $this->impersonation->assertCanChangeSecurity();

        return DB::transaction(function () use ($target, $reason): User {
            $oldValues = ['must_change_password' => $target->must_change_password];

            User::withoutAuditing(function () use ($target): void {
                $target->must_change_password = true;
                $target->save();
            });

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.user.password_change_forced',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $target->id,
                auditableUuid: $target->uuid,
                oldValues: $oldValues,
                newValues: ['must_change_password' => true],
                reason: $reason,
                metadata: [
                    'organization_id' => $target->organization_id,
                ],
            ));

            $this->passwordChangeSideEffects->handle(
                user: $target,
                keepSessionId: null,
                portal: 'app',
            );

            return $target->fresh() ?? $target;
        });
    }
}
