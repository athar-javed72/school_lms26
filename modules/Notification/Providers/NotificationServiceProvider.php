<?php

declare(strict_types=1);

namespace Modules\Notification\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Contracts\TenantHostResolver;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Notification\Adapters\FakeSmsGateway;
use Modules\Notification\Adapters\LogSmsGateway;
use Modules\Notification\Adapters\NotificationOtpDelivery;
use Modules\Notification\Console\Commands\ReleaseQuietHoursCommand;
use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Contracts\SmsGateway;
use Modules\Notification\Data\NotificationEventDefinition;
use Modules\Notification\Definitions\Navigation;
use Modules\Notification\Listeners\DispatchNotificationsForEvent;
use Modules\Notification\Models\NotificationDeliveryAttempt;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Models\NotificationPreference;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Models\NotificationTemplate;
use Modules\Notification\Services\NotificationDispatcher;
use Modules\Notification\Services\Resolvers\ApprovalRequesterResolver;
use Modules\Notification\Services\Resolvers\ApprovalStepAssigneesResolver;
use Modules\Notification\Services\Resolvers\OrganizationOwnersResolver;
use Modules\Notification\Services\Resolvers\UserRecipientResolver;
use Modules\Notification\Services\Resolvers\UsersWithRoleInBranchResolver;
use Modules\Notification\Services\SmsGatewayFactory;
use Modules\Notification\Services\TenantRunner;
use Modules\Notification\Support\NotificationEventRegistry;
use Modules\Notification\Support\RecipientResolverRegistry;

final class NotificationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'notification';

    public function register(): void
    {
        $this->app->singleton(NotificationEventRegistry::class);
        $this->app->singleton(RecipientResolverRegistry::class);
        $this->app->singleton(SmsGatewayFactory::class);
        $this->app->singleton(FakeSmsGateway::class);
        $this->app->scoped(TenantRunner::class);

        $this->app->bind(SmsGateway::class, static function (Application $app): SmsGateway {
            if ($app->environment('testing')) {
                return $app->make(FakeSmsGateway::class);
            }

            if ($app->environment('local')) {
                return $app->make(LogSmsGateway::class);
            }

            $candidates = $app->make(SmsGatewayFactory::class)->candidates(identityCritical: false);

            return $candidates !== [] ? $candidates[0]->gateway : $app->make(LogSmsGateway::class);
        });

        // Wraps Identity's binding (log/email) so organization-less users keep the legacy delivery;
        // tests that swap OtpDelivery with instance() bypass the wrapper.
        $this->app->extend(OtpDelivery::class, static fn (OtpDelivery $legacy, Application $app): OtpDelivery => new NotificationOtpDelivery(
            dispatcher: $app->make(NotificationDispatcher::class),
            hosts: $app->make(TenantHostResolver::class),
            fallback: $legacy,
        ));
    }

    protected function routeFiles(): array
    {
        return ['app', 'platform', 'webhooks'];
    }

    protected function morphMap(): array
    {
        return [
            'notification_template' => NotificationTemplate::class,
            'notification_provider' => NotificationProvider::class,
            'notification_rule' => NotificationRule::class,
            'notification_dispatch' => NotificationDispatch::class,
            'notification_delivery_attempt' => NotificationDeliveryAttempt::class,
            'notification_preference' => NotificationPreference::class,
        ];
    }

    protected function consoleCommands(): array
    {
        return [
            ReleaseQuietHoursCommand::class,
        ];
    }

    protected function contributions(): void
    {
        /** @var NavigationRegistry $navigation */
        $navigation = $this->app->make(NavigationRegistry::class);
        $navigation->addMany(Navigation::items());

        /** @var RecipientResolverRegistry $resolvers */
        $resolvers = $this->app->make(RecipientResolverRegistry::class);
        foreach ($this->defaultResolvers() as $resolverClass) {
            /** @var RecipientResolver $resolver */
            $resolver = $this->app->make($resolverClass);
            $resolvers->register($resolver);
        }

        /** @var NotificationEventRegistry $events */
        $events = $this->app->make(NotificationEventRegistry::class);
        $this->registerContributedEvents($events);

        foreach ($events->eventClasses() as $eventClass) {
            Event::listen($eventClass, DispatchNotificationsForEvent::class);
        }
    }

    /**
     * Scans every module for Definitions/NotificationEvents.php, the same way Settings collects settings.
     */
    private function registerContributedEvents(NotificationEventRegistry $registry): void
    {
        /** @var array<string, array{folder?: mixed}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $moduleKey => $meta) {
            $folder = $meta['folder'] ?? null;
            if (! is_string($folder) || $folder === '') {
                continue;
            }

            $class = "Modules\\{$folder}\\Definitions\\NotificationEvents";
            if (! class_exists($class) || ! method_exists($class, 'definitions')) {
                continue;
            }

            /** @var list<array<string, mixed>> $definitions */
            $definitions = $class::definitions();
            foreach ($definitions as $entry) {
                $registry->register(NotificationEventDefinition::fromArray($entry, (string) $moduleKey));
            }
        }
    }

    /**
     * @return list<class-string<RecipientResolver>>
     */
    private function defaultResolvers(): array
    {
        return [
            UserRecipientResolver::class,
            UsersWithRoleInBranchResolver::class,
            OrganizationOwnersResolver::class,
            ApprovalStepAssigneesResolver::class,
            ApprovalRequesterResolver::class,
        ];
    }
}
