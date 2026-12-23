<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Identity\Events\TwoFactorReset;
use Modules\Identity\Models\User;

final class ResetTwoFactor
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly ImpersonationGuard $impersonation,
    ) {}

    public function execute(User $target, string $reason): User
    {
        $this->impersonation->assertCanChangeSecurity();
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($target, $reason): User {
            $oldValues = [
                'two_factor_confirmed_at' => $target->two_factor_confirmed_at?->format('Y-m-d H:i:s'),
            ];

            User::withoutAuditing(function () use ($target): void {
                $target->two_factor_secret = null;
                $target->two_factor_recovery_codes = null;
                $target->two_factor_confirmed_at = null;
                $target->save();
            });

            event(new TwoFactorReset(
                organizationId: $target->organization_id,
                userId: (int) $target->id,
            ));

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.user.two_factor_reset',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $target->id,
                auditableUuid: $target->uuid,
                oldValues: $oldValues,
                newValues: [
                    'two_factor_confirmed_at' => null,
                ],
                reason: $reason,
                metadata: [
                    'organization_id' => $target->organization_id,
                    'masked_fields' => ['two_factor_secret', 'two_factor_recovery_codes'],
                ],
            ));

            return $target->fresh() ?? $target;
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
