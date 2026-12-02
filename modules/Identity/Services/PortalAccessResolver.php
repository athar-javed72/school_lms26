<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Core\Enums\Portal;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;

final class PortalAccessResolver
{
    /**
     * @var array<string, callable(User): bool>
     */
    private array $resolvers = [];

    /**
     * @param  callable(User): bool  $resolver
     */
    public function register(Portal|string $portal, callable $resolver): void
    {
        $key = $portal instanceof Portal ? $portal->value : $portal;
        $this->resolvers[$key] = $resolver;
    }

    public function allows(User $user, Portal|string $portal): bool
    {
        $key = $portal instanceof Portal ? $portal->value : $portal;

        return match ($key) {
            Portal::App->value => $this->hasActiveStaffAssignment($user),
            Portal::Platform->value => $this->hasPlatformRole($user),
            default => isset($this->resolvers[$key]) && ($this->resolvers[$key])($user),
        };
    }

    private function hasActiveStaffAssignment(User $user): bool
    {
        if ($user->isPlatformUser()) {
            return false;
        }

        $today = now()->toDateString();

        return UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('starts_on', '<=', $today)
            ->where(static function ($query) use ($today): void {
                $query->whereNull('ends_on')
                    ->orWhere('ends_on', '>=', $today);
            })
            ->exists();
    }

    private function hasPlatformRole(User $user): bool
    {
        if (! $user->isPlatformUser()) {
            return false;
        }

        return PlatformUserRole::query()
            ->where('user_id', $user->id)
            ->exists();
    }
}
