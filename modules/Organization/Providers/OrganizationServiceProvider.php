<?php

declare(strict_types=1);

namespace Modules\Organization\Providers;

use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry;
use Modules\Core\Contracts\History\RecordHistoryRegistry;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Contracts\Tenancy\ScopeCodeResolver;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Organization\Contracts\InstitutionCurriculumUpdater;
use Modules\Organization\Contracts\OnboardingSteps;
use Modules\Organization\Contributions\BranchHistorySubject;
use Modules\Organization\Contributions\OnboardingChecklistWidget;
use Modules\Organization\Definitions\Navigation;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Organization\Models\OrganizationOnboardingStep;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Modules\Organization\Services\InstitutionCurriculumUpdaterService;
use Modules\Organization\Services\OrganizationScopeCodeResolver;
use Modules\Organization\Support\BranchDeactivationRegistry;
use Modules\Organization\Support\OnboardingStepRegistry;

final class OrganizationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'organization';

    public function register(): void
    {
        $this->app->singleton(ScopeCodeResolver::class, OrganizationScopeCodeResolver::class);
        $this->app->singleton(OnboardingStepRegistry::class);
        $this->app->singleton(OnboardingSteps::class, static fn ($app): OnboardingStepRegistry => $app->make(OnboardingStepRegistry::class));
        $this->app->singleton(InstitutionCurriculumUpdater::class, InstitutionCurriculumUpdaterService::class);
        $this->app->singleton(BranchDeactivationRegistry::class);
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function contributions(): void
    {
        /** @var NavigationRegistry $navigation */
        $navigation = $this->app->make(NavigationRegistry::class);
        $navigation->addMany(Navigation::items());

        /** @var OnboardingStepRegistry $onboarding */
        $onboarding = $this->app->make(OnboardingStepRegistry::class);
        $onboarding->register('profile', 'organization::screens.onboarding.steps.profile', 'app.organization.profile.show', 10);
        $onboarding->register('institutions', 'organization::screens.onboarding.steps.institutions', 'app.organization.institutions.index', 20);
        $onboarding->register('branches', 'organization::screens.onboarding.steps.branches', 'app.organization.branches.index', 30);
        $onboarding->register('shifts', 'organization::screens.onboarding.steps.shifts', 'app.organization.shifts.index', 40);

        $this->app->make(DashboardWidgetRegistry::class)
            ->register($this->app->make(OnboardingChecklistWidget::class));
        $this->app->make(RecordHistoryRegistry::class)
            ->register(new BranchHistorySubject);
    }

    protected function morphMap(): array
    {
        return [
            'organization' => Organization::class,
            'institution' => Institution::class,
            'branch' => Branch::class,
            'branch_bank_account' => BranchBankAccount::class,
            'department' => Department::class,
            'shift' => Shift::class,
            'room' => Room::class,
            'organization_onboarding_step' => OrganizationOnboardingStep::class,
        ];
    }
}
