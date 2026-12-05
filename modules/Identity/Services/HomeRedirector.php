<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;
use Modules\Organization\Models\OrganizationOnboardingStep;

final class HomeRedirector
{
    public function url(?User $user = null): string
    {
        $user ??= auth()->user();

        if ($user instanceof User && $user->isPlatformUser()) {
            return route('platform.identity.profile.show');
        }

        if ($user instanceof User && app(TenantContext::class)->hasOrganization() && $this->onboardingOpen()) {
            return route('app.organization.onboarding.show');
        }

        return route('app.identity.profile.show');
    }

    private function onboardingOpen(): bool
    {
        $required = ['profile', 'institutions', 'branches', 'shifts'];
        $completed = OrganizationOnboardingStep::query()
            ->whereIn('step_key', $required)
            ->pluck('step_key')
            ->unique()
            ->count();

        return $completed < count($required);
    }
}
