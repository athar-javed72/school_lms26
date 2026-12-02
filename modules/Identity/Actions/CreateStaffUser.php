<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Services\PhoneNumberNormalizer;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

final class CreateStaffUser
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly PhoneNumberNormalizer $phoneNormalizer,
    ) {}

    public function execute(
        string $name,
        string $locale,
        ?string $nameUr = null,
        ?string $email = null,
        ?string $mobile = null,
        ?string $username = null,
        ?int $preferredBranchId = null,
        ?string $password = null,
        bool $mustChangePassword = false,
    ): User {
        return DB::transaction(function () use (
            $name,
            $locale,
            $nameUr,
            $email,
            $mobile,
            $username,
            $preferredBranchId,
            $password,
            $mustChangePassword,
        ): User {
            $invite = $password === null || $password === '';
            $mustChange = $mustChangePassword || $invite;
            $resolvedPassword = $invite ? Str::password(32) : $password;

            $mobileE164 = null;
            if (is_string($mobile) && trim($mobile) !== '') {
                $mobileE164 = $this->phoneNormalizer->toE164($mobile);
            }

            $normalizedEmail = is_string($email) && $email !== '' ? mb_strtolower(trim($email)) : null;

            $user = User::withoutAuditing(function () use (
                $name,
                $nameUr,
                $normalizedEmail,
                $mobileE164,
                $username,
                $resolvedPassword,
                $locale,
                $preferredBranchId,
                $mustChange,
            ): User {
                return User::query()->create([
                    'name' => $name,
                    'name_ur' => $nameUr,
                    'email' => $normalizedEmail,
                    'mobile_e164' => $mobileE164,
                    'username' => $username !== null && $username !== '' ? $username : null,
                    'password' => $resolvedPassword,
                    'locale' => $locale,
                    'status' => UserStatus::Active,
                    'must_change_password' => $mustChange,
                    'preferred_branch_id' => $preferredBranchId,
                ]);
            });

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.user.created',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $user->id,
                auditableUuid: $user->uuid,
                oldValues: null,
                newValues: [
                    'name' => $user->name,
                    'name_ur' => $user->name_ur,
                    'email' => $user->email,
                    'mobile_e164' => $user->mobile_e164,
                    'username' => $user->username,
                    'locale' => $user->locale,
                    'status' => $user->status->value,
                    'must_change_password' => $user->must_change_password,
                    'preferred_branch_id' => $user->preferred_branch_id,
                ],
                reason: null,
                metadata: [
                    'organization_id' => $user->organization_id,
                ],
            ));

            return $user;
        });
    }
}
