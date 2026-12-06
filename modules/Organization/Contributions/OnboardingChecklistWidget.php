<?php

declare(strict_types=1);

namespace Modules\Organization\Contributions;

use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Organization\Support\OnboardingStepRegistry;

final class OnboardingChecklistWidget implements DashboardWidget
{
    public function __construct(
        private readonly OnboardingStepRegistry $steps,
    ) {}

    public function key(): string
    {
        return 'organization.onboarding_checklist';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.onboarding';
    }

    public function moduleKey(): string
    {
        return 'organization';
    }

    public function permission(): string
    {
        return 'organization.onboarding.manage';
    }

    public function width(): int
    {
        return 12;
    }

    public function roles(): array
    {
        return ['org_owner', 'org_admin'];
    }

    public function portals(): array
    {
        return ['app'];
    }

    public function source(): string
    {
        return 'live';
    }

    public function isVisible(): bool
    {
        foreach ($this->steps->steps() as $step) {
            if ($step['completed'] !== true) {
                return true;
            }
        }

        return false;
    }

    public function payload(): array
    {
        $steps = [];
        foreach ($this->steps->steps() as $step) {
            $steps[] = [
                'key' => $step['key'],
                'label' => __($step['label_key']),
                'completed' => $step['completed'],
                'href' => route($step['route']),
            ];
        }

        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => $this->isVisible(),
            'as_of' => null,
            'empty' => $steps === [],
            'body' => ['steps' => $steps],
        ];
    }
}
