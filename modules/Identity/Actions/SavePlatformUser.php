<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

final class SavePlatformUser
{
    /**
     * @var list<string>
     */
    public const ROLE_SLUGS = [
        'platform_super_admin',
        'platform_support',
        'platform_billing',
    ];

    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        ?User $user,
        int $actorId,
        string $name,
        string $email,
        string $roleSlug,
        string $reason,
    ): User {
        if (! in_array($roleSlug, self::ROLE_SLUGS, true)) {
            throw new DomainRuleViolation(
                errorCode: 'identity.platform_role_invalid',
                translationKey: 'identity::errors.platform_role_invalid',
            );
        }

        $role = Role::query()->where('slug', $roleSlug)->first();
        if (! $role instanceof Role) {
            throw new DomainRuleViolation(
                errorCode: 'identity.platform_role_invalid',
                translationKey: 'identity::errors.platform_role_invalid',
            );
        }

        return DB::transaction(function () use ($user, $actorId, $name, $email, $role, $reason): User {
            $creating = $user === null;

            if ($user === null) {
                $user = User::withoutAuditing(static function () use ($name, $email): User {
                    return User::factory()->platformUser()->create([
                        'name' => $name,
                        'email' => mb_strtolower(trim($email)),
                        'password' => Str::password(24),
                        'locale' => 'en',
                        'status' => UserStatus::Active,
                        'must_change_password' => true,
                    ]);
                });
            } else {
                $user->forceFill([
                    'name' => $name,
                    'email' => mb_strtolower(trim($email)),
                ])->save();
            }

            PlatformUserRole::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            PlatformUserRole::query()->create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'assigned_by' => $actorId,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $this->audit->record(new AuditEntry(
                action: $creating ? 'identity.platform_user.created' : 'identity.platform_user.updated',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $user->id,
                auditableUuid: $user->uuid,
                oldValues: null,
                newValues: ['email' => $user->email, 'role' => $role->slug],
                reason: $reason,
                metadata: ['organization_id' => null],
            ));

            return $user;
        });
    }
}
