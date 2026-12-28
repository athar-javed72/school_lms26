<?php

declare(strict_types=1);

namespace Modules\Core\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Request;
use Illuminate\Queue\Queue;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Core\Adapters\Dns\SystemDnsResolver;
use Modules\Core\Adapters\VirusScanning\ClamAvScanner;
use Modules\Core\Adapters\VirusScanning\NullScanner;
use Modules\Core\Console\Commands\PurgeIdempotencyKeysCommand;
use Modules\Core\Console\Commands\PurgeTempFilesCommand;
use Modules\Core\Console\Commands\RelockPeriodsCommand;
use Modules\Core\Console\Commands\SmokeQueueCommand;
use Modules\Core\Contracts\Authorization\BranchAccessResolver;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\DnsResolver;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Contracts\History\RecordHistoryRegistry as RecordHistoryRegistryContract;
use Modules\Core\Contracts\ImpersonationHandoff;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Contracts\OrganizationSettingsApplicator;
use Modules\Core\Contracts\PlanLimitChecker;
use Modules\Core\Contracts\SettingReader;
use Modules\Core\Contracts\TenantHostResolver;
use Modules\Core\Contracts\VirusScanner;
use Modules\Core\Database\Schema\BlueprintMacros;
use Modules\Core\Definitions\Navigation as CoreNavigation;
use Modules\Core\Http\Controllers\App\FileController;
use Modules\Core\Http\Controllers\CspReportController;
use Modules\Core\Http\Controllers\HealthController;
use Modules\Core\Http\CspNonce;
use Modules\Core\Http\Middleware\EnsureInternalNetwork;
use Modules\Core\Http\Middleware\EnsureTenantMatchesUser;
use Modules\Core\Http\Middleware\SetBranchContext;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\IdempotencyKey;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Models\StoredFile;
use Modules\Core\Models\WebhookReceipt;
use Modules\Core\Routing\RouteMacros;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Core\Services\DefaultEntitlementChecker;
use Modules\Core\Services\FileStorageService;
use Modules\Core\Services\Formatting;
use Modules\Core\Services\ImageProcessor;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Core\Services\NullImpersonationHandoff;
use Modules\Core\Services\NullOrganizationSettingsApplicator;
use Modules\Core\Services\NullPlanLimitChecker;
use Modules\Core\Services\NullSettingReader;
use Modules\Core\Services\NullTenantHostResolver;
use Modules\Core\Services\NumberingService;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Services\PhoneNumberNormalizer;
use Modules\Core\Services\PiiMasker;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Support\Authorization\DenyAllPermissionChecker;
use Modules\Core\Support\Authorization\EmptyBranchAccessResolver;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Support\History\RecordHistoryRegistry;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Core\Support\Period\PeriodOpenItemRegistry;
use Modules\Core\Support\Registries\NavigationRegistryImpl;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Modules\Core\Support\TenantCache;
use Modules\Core\Tenancy\TenantContext;

final class CoreServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'core';

    public function register(): void
    {
        $this->app->singleton(CspNonce::class);
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(TenantCache::class);
        $this->app->singleton(NavigationRegistry::class, NavigationRegistryImpl::class);
        $this->app->singleton(NumberingFormatRegistry::class);
        $this->app->singleton(AssignedScopeRegistry::class);
        $this->app->singleton(SeparationOfDuties::class);
        $this->app->singleton(ImpersonationGuard::class);
        $this->app->singleton(PiiMasker::class);
        $this->app->singleton(DnsResolver::class, SystemDnsResolver::class);
        $this->app->singleton(OutboundUrlGuard::class);
        $this->app->singleton(OrganizationSettingsApplicator::class, NullOrganizationSettingsApplicator::class);
        $this->app->singleton(TenantHostResolver::class, NullTenantHostResolver::class);
        $this->app->singleton(ImpersonationHandoff::class, NullImpersonationHandoff::class);
        $this->app->singleton(PlanLimitChecker::class, NullPlanLimitChecker::class);

        $this->app->singleton(ImageProcessor::class);
        $this->app->singleton(NumberingService::class);
        $this->app->singleton(FileStorageService::class);
        $this->app->singleton(PeriodLockService::class);
        $this->app->singleton(SettingReader::class, NullSettingReader::class);
        $this->app->singleton(PeriodOpenItemRegistry::class);
        $this->app->singleton(RecordHistoryRegistryContract::class, RecordHistoryRegistry::class);
        $this->app->singleton(PhoneNumberNormalizer::class);
        $this->app->singleton(BulkOperationRunner::class);

        $this->app->singleton(EntitlementChecker::class, DefaultEntitlementChecker::class);
        $this->app->singleton(PermissionChecker::class, DenyAllPermissionChecker::class);
        $this->app->singleton(BranchAccessResolver::class, EmptyBranchAccessResolver::class);

        $this->app->bind(VirusScanner::class, static function (): VirusScanner {
            if ((bool) config('services.clamav.enabled', false)) {
                return new ClamAvScanner(
                    host: (string) config('services.clamav.host', 'clamav'),
                    port: (int) config('services.clamav.port', 3310),
                    timeout: (int) config('services.clamav.timeout', 10),
                );
            }

            return new NullScanner;
        });
    }

    public function boot(): void
    {
        parent::boot();

        BlueprintMacros::register();
        RouteMacros::register();
        $this->registerBladeDirectives();
        $this->registerQueueTenantPayloadHook();

        Model::shouldBeStrict(! $this->app->isProduction());

        $this->registerPolicyAndFactoryGuessers();
        $this->registerPermissionGates();
        $this->registerRateLimiters();
        $this->registerSystemRoutes();
        $this->registerAboutCommandSection();

        $this->app->booted(static function (): void {
            Relation::requireMorphMap();
        });
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function contributions(): void
    {
        $this->app->make(NavigationRegistry::class)->addMany(CoreNavigation::items());
    }

    protected function morphMap(): array
    {
        return [
            'numbering_sequence' => NumberingSequence::class,
            'stored_file' => StoredFile::class,
            'file_attachment' => FileAttachment::class,
            'period_lock' => PeriodLock::class,
            'idempotency_key' => IdempotencyKey::class,
            'webhook_receipt' => WebhookReceipt::class,
            'bulk_operation' => BulkOperation::class,
        ];
    }

    protected function consoleCommands(): array
    {
        return [
            SmokeQueueCommand::class,
            PurgeIdempotencyKeysCommand::class,
            PurgeTempFilesCommand::class,
            RelockPeriodsCommand::class,
        ];
    }

    private function registerBladeDirectives(): void
    {
        Blade::directive('number', static function (string $expression): string {
            return '<?php echo \\'.Formatting::class."::renderNumber({$expression})->toHtml(); ?>";
        });

        Blade::directive('idempotencyField', static function (): string {
            return '<?php echo \'<input type="hidden" name="_idempotency" value="\'.e((string) \\Illuminate\\Support\\Str::ulid()).\'">\'; ?>';
        });
    }

    private function registerQueueTenantPayloadHook(): void
    {
        Queue::createPayloadUsing(static function (?string $connection, ?string $queue, array $payload): array {
            $command = $payload['data']['command'] ?? null;
            if (is_object($command) && method_exists($command, 'captureTenantContext')) {
                $command->captureTenantContext();
            }

            if (! app()->bound(TenantContext::class)) {
                return [];
            }

            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if (! $context->hasOrganization()) {
                return [];
            }

            return [
                'darsora_tenant' => [
                    'organization_id' => $context->organizationId,
                    'organization_uuid' => $context->organizationUuid,
                    'branch_id' => $context->activeBranchId,
                    'allowed_branch_ids' => $context->allowedBranchIds,
                    'user_id' => $context->userId,
                    'correlation_id' => $context->correlationId ?? CorrelationId::current(),
                    'locale' => $context->locale,
                    'timezone' => $context->timezone,
                    'read_only' => $context->readOnly,
                ],
            ];
        });
    }

    private function registerPolicyAndFactoryGuessers(): void
    {
        Gate::guessPolicyNamesUsing(static function (string $modelClass): string {
            if (preg_match('/^Modules\\\\([^\\\\]+)\\\\Models\\\\(.+)$/', $modelClass, $matches) === 1) {
                return "Modules\\{$matches[1]}\\Policies\\{$matches[2]}Policy";
            }

            $class = str_replace('\\Models\\', '\\Policies\\', $modelClass).'Policy';

            return $class;
        });

        Factory::guessFactoryNamesUsing(static function (string $modelName): string {
            if (preg_match('/^Modules\\\\([^\\\\]+)\\\\Models\\\\(.+)$/', $modelName, $matches) === 1) {
                /** @var class-string<Factory<Model>> $factory */
                $factory = "Modules\\{$matches[1]}\\Database\\Factories\\{$matches[2]}Factory";

                return $factory;
            }

            /** @var class-string<Factory<Model>> $factory */
            $factory = 'Database\\Factories\\'.class_basename($modelName).'Factory';

            return $factory;
        });
    }

    private function registerPermissionGates(): void
    {
        Gate::before(static function (?Authenticatable $user, string $ability): ?bool {
            if ($ability === 'platform.impersonation.end') {
                return $user !== null && session()->has('impersonator_id');
            }

            if (! str_starts_with($ability, 'platform.') && ! str_starts_with($ability, 'organization.')) {
                return null;
            }

            if ($user === null) {
                return false;
            }

            return app(PermissionChecker::class)->can($user, $ability);
        });
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('api', static function (Request $request): array {
            /** @var mixed $user */
            $user = $request->user();
            $token = is_object($user) && method_exists($user, 'currentAccessToken')
                ? $user->currentAccessToken()
                : null;

            $tokenKey = is_object($token) && isset($token->id)
                ? 'token:'.(string) $token->id
                : ($request->bearerToken() !== null
                    ? 'bearer:'.hash('sha256', $request->bearerToken())
                    : 'ip:'.(string) $request->ip());

            $orgId = is_object($user) && isset($user->organization_id)
                ? (string) $user->organization_id
                : 'ip:'.(string) $request->ip();

            return [
                Limit::perMinute(60)->by('api:'.$tokenKey),
                Limit::perMinute(600)->by('api:org:'.$orgId),
            ];
        });

        RateLimiter::for('auth', static function (Request $request): Limit {
            $identifier = $request->input('identifier') ?? $request->input('email') ?? '';
            $normalized = is_string($identifier) ? Str::lower(trim($identifier)) : '';

            return Limit::perMinute(5)->by($normalized.'|'.(string) $request->ip());
        });

        RateLimiter::for('public', static function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('webhooks', static function (Request $request): Limit {
            $provider = $request->route('provider');
            $organizationUuid = $request->route('organization_uuid');

            $providerKey = is_string($provider) ? $provider : 'unknown';
            $orgKey = is_string($organizationUuid) ? $organizationUuid : (string) $request->ip();

            return Limit::perMinute(120)->by($providerKey.'|'.$orgKey);
        });

        RateLimiter::for('adms', static function (Request $request): Limit {
            $serial = $request->query('SN') ?? $request->input('SN') ?? $request->ip();
            $serialKey = is_string($serial) && $serial !== '' ? $serial : (string) $request->ip();

            return Limit::perMinute(60)->by($serialKey);
        });

        RateLimiter::for('exports', static function (Request $request): Limit {
            $user = $request->user();
            $key = $user !== null ? (string) $user->getAuthIdentifier() : (string) $request->ip();

            return Limit::perMinute(5)->by('exports:'.$key);
        });

        RateLimiter::for('csp-reports', static function (Request $request): Limit {
            return Limit::perMinute(60)->by('csp-reports:'.(string) $request->ip());
        });
    }

    private function registerSystemRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::get('/internal/health/ready', HealthController::class)
            ->middleware(EnsureInternalNetwork::class)
            ->name('internal.health.ready');

        $reportPath = (string) config('security.csp.report_path', '/csp-reports');
        $reportRoute = (string) config('security.csp.report_route', 'core.csp_reports.store');

        Route::post($reportPath, CspReportController::class)
            ->middleware('throttle:csp-reports')
            ->name($reportRoute);

        Route::get('/files/{stored_file}', FileController::class)
            ->middleware(['tenant.web', 'auth', EnsureTenantMatchesUser::class, SetBranchContext::class, SubstituteBindings::class, 'signed'])
            ->name('core.files.show');
    }

    private function registerAboutCommandSection(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        AboutCommand::add('Providers', static function (): array {
            /** @var list<class-string> $providers */
            $providers = require base_path('bootstrap/providers.php');
            $rows = [];

            foreach ($providers as $index => $providerClass) {
                $label = sprintf('%02d. %s', $index + 1, $providerClass);
                $rows[$label] = str_starts_with($providerClass, 'App\\') ? 'App' : 'Module';
            }

            return $rows;
        });
    }
}
