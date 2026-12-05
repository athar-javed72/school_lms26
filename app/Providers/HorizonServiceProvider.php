<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();
    }

    /**
     * Register the Horizon gate.
     *
     * Horizon is platform-super-admin only. Every other user is denied outside
     * the local environment, where Horizon bypasses this gate.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', static function (mixed $user = null): bool {
            if (! $user instanceof User) {
                return false;
            }

            $roleId = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->value('id');
            if (! is_numeric($roleId)) {
                return false;
            }

            return PlatformUserRole::query()
                ->where('user_id', $user->id)
                ->where('role_id', (int) $roleId)
                ->whereNull('revoked_at')
                ->exists();
        });
    }
}
