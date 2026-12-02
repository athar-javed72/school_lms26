<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PhoneNumberNormalizer;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;

final class UpdateUser
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly PhoneNumberNormalizer $phoneNormalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(User $target, array $attributes, ?string $reason = null): User
    {
        return DB::transaction(function () use ($target, $attributes, $reason): User {
            $protectedFields = ['email', 'mobile_e164', 'username', 'status'];
            $touchesProtected = false;

            foreach ($protectedFields as $field) {
                if (array_key_exists($field, $attributes)) {
                    $touchesProtected = true;
                    break;
                }
            }

            if ($touchesProtected && $this->targetHasActiveOrgOwner($target)) {
                $this->requireReason($reason);
            }

            $oldValues = [];
            $newValues = [];

            if (array_key_exists('name', $attributes)) {
                $oldValues['name'] = $target->name;
                $newValues['name'] = (string) $attributes['name'];
                $target->name = (string) $attributes['name'];
            }

            if (array_key_exists('name_ur', $attributes)) {
                $oldValues['name_ur'] = $target->name_ur;
                $newValues['name_ur'] = $attributes['name_ur'];
                $target->name_ur = is_string($attributes['name_ur']) ? $attributes['name_ur'] : null;
            }

            if (array_key_exists('email', $attributes)) {
                $email = is_string($attributes['email']) && $attributes['email'] !== ''
                    ? mb_strtolower(trim($attributes['email']))
                    : null;
                $oldValues['email'] = $target->email;
                $newValues['email'] = $email;
                $target->email = $email;
            }

            if (array_key_exists('mobile', $attributes) || array_key_exists('mobile_e164', $attributes)) {
                $raw = $attributes['mobile'] ?? $attributes['mobile_e164'] ?? null;
                $mobileE164 = is_string($raw) && trim($raw) !== ''
                    ? $this->phoneNormalizer->toE164($raw)
                    : null;
                $oldValues['mobile_e164'] = $target->mobile_e164;
                $newValues['mobile_e164'] = $mobileE164;
                $target->mobile_e164 = $mobileE164;
            }

            if (array_key_exists('username', $attributes)) {
                $username = is_string($attributes['username']) && $attributes['username'] !== ''
                    ? $attributes['username']
                    : null;
                $oldValues['username'] = $target->username;
                $newValues['username'] = $username;
                $target->username = $username;
            }

            if (array_key_exists('locale', $attributes)) {
                $oldValues['locale'] = $target->locale;
                $newValues['locale'] = (string) $attributes['locale'];
                $target->locale = (string) $attributes['locale'];
            }

            if (array_key_exists('preferred_branch_id', $attributes)) {
                $branchId = is_numeric($attributes['preferred_branch_id'])
                    ? (int) $attributes['preferred_branch_id']
                    : null;
                $oldValues['preferred_branch_id'] = $target->preferred_branch_id;
                $newValues['preferred_branch_id'] = $branchId;
                $target->preferred_branch_id = $branchId;
            }

            if ($newValues === []) {
                return $target;
            }

            User::withoutAuditing(function () use ($target): void {
                $target->save();
            });

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.user.updated',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $target->id,
                auditableUuid: $target->uuid,
                oldValues: $oldValues,
                newValues: $newValues,
                reason: $reason,
                metadata: [
                    'organization_id' => $target->organization_id,
                ],
            ));

            return $target->fresh() ?? $target;
        });
    }

    private function targetHasActiveOrgOwner(User $target): bool
    {
        $today = CarbonImmutable::today();

        return UserRoleAssignment::query()
            ->where('user_id', $target->id)
            ->where('organization_id', $target->organization_id)
            ->whereHas('role', static fn ($q) => $q->where('slug', 'org_owner'))
            ->get()
            ->contains(static fn (UserRoleAssignment $assignment): bool => $assignment->isActiveOn($today));
    }

    private function requireReason(?string $reason): string
    {
        $trimmed = trim($reason ?? '');
        if (mb_strlen($trimmed) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'identity.protected_user_reason',
                translationKey: 'identity::errors.protected_user_reason',
            );
        }

        return $trimmed;
    }
}
