<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Contracts\Authorization\BranchAccessResolver;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Identity\Adapters\EmailOtpDelivery;
use Modules\Identity\Adapters\HibpBreachedPasswordChecker;
use Modules\Identity\Adapters\LogOtpDelivery;
use Modules\Identity\Console\Commands\CreatePlatformAdminCommand;
use Modules\Identity\Console\Commands\PruneOtpsCommand;
use Modules\Identity\Console\Commands\SyncPermissionsCommand;
use Modules\Identity\Contracts\BreachedPasswordChecker;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Contracts\TenantIdentitySetup;
use Modules\Identity\Contracts\UserPreferenceStore;
use Modules\Identity\Definitions\Navigation;
use Modules\Identity\Models\IdentityPermissionSuggestion;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\DatabaseUserPreferenceStore;
use Modules\Identity\Services\IdentityBranchAccessResolver;
use Modules\Identity\Services\OrganizationPasswordBroker;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\PermissionResolver;
use Modules\Identity\Services\PortalAccessResolver;
use Modules\Identity\Services\TenantIdentitySetup as TenantIdentitySetupService;
use Modules\Identity\Support\PermissionRegistry;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'identity';

    public function register(): void
    {
        $this->app->register(FortifyServiceProvider::class);

        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(PermissionCache::class);
        $this->app->singleton(PermissionResolver::class);
        $this->app->singleton(PortalAccessResolver::class);
        $this->app->singleton(IdentityBranchAccessResolver::class);

        $this->app->bind(PermissionChecker::class, PermissionResolver::class);
        $this->app->bind(BranchAccessResolver::class, IdentityBranchAccessResolver::class);

        $this->app->singleton(UserPreferenceStore::class, DatabaseUserPreferenceStore::class);
        $this->app->singleton(OrganizationPasswordBroker::class);
        $this->app->bind(TenantIdentitySetup::class, TenantIdentitySetupService::class);

        $this->app->bind(OtpDelivery::class, static function (): OtpDelivery {
            if (app()->environment(['local', 'staging'])) {
                return app(LogOtpDelivery::class);
            }

            return app(EmailOtpDelivery::class);
        });

        $this->app->singleton(BreachedPasswordChecker::class, HibpBreachedPasswordChecker::class);

        $this->app->when(PermissionResolver::class)
            ->needs(CacheRepository::class)
            ->give(static fn (): CacheRepository => Cache::store());
    }

    protected function contributions(): void
    {
        /** @var PermissionRegistry $registry */
        $registry = $this->app->make(PermissionRegistry::class);

        /** @var array<string, array{folder?: mixed}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $moduleMeta) {
            $folder = $moduleMeta['folder'] ?? null;
            if (! is_string($folder) || $folder === '') {
                continue;
            }

            $class = "Modules\\{$folder}\\Definitions\\Permissions";
            if (! class_exists($class) || ! method_exists($class, 'definitions')) {
                continue;
            }

            foreach ($class::definitions() as $entry) {
                $registry->register($entry);
            }
        }

        /** @var SeparationOfDuties $sod */
        $sod = $this->app->make(SeparationOfDuties::class);

        /** @var NavigationRegistry $navigation */
        $navigation = $this->app->make(NavigationRegistry::class);
        $navigation->addMany(Navigation::items());

        $sod->register('SOD-07', static function (Authenticatable $actor, array $context): bool {
            $targetUserId = $context['target_user_id'] ?? $context['user_id'] ?? null;

            if (! is_numeric($targetUserId)) {
                return true;
            }

            $actorId = $actor->getAuthIdentifier();

            return ! is_numeric($actorId) || (int) $actorId !== (int) $targetUserId;
        });
    }

    protected function routeFiles(): array
    {
        return ['app', 'auth', 'platform'];
    }

    protected function morphMap(): array
    {
        return [
            'user' => User::class,
            'role' => Role::class,
            'permission' => Permission::class,
            'user_role_assignment' => UserRoleAssignment::class,
            'user_permission_override' => UserPermissionOverride::class,
            'platform_user_role' => PlatformUserRole::class,
            'identity_permission_suggestion' => IdentityPermissionSuggestion::class,
            'trusted_device' => TrustedDevice::class,
            'one_time_password' => OneTimePassword::class,
        ];
    }

    protected function consoleCommands(): array
    {
        return [
            SyncPermissionsCommand::class,
            PruneOtpsCommand::class,
            CreatePlatformAdminCommand::class,
        ];
    }
}
