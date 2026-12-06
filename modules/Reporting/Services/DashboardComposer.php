<?php

declare(strict_types=1);

namespace Modules\Reporting\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Contracts\UserPreferenceStore;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;

final class DashboardComposer
{
    /**
     * @var list<string>
     */
    private const ROLE_PRECEDENCE = [
        'org_owner', 'org_admin', 'principal', 'vice_principal', 'branch_manager',
        'accountant', 'hr_manager', 'exam_controller', 'academic_coordinator', 'hod',
        'admission_officer', 'class_teacher', 'subject_teacher', 'cashier', 'receptionist',
        'librarian', 'transport_manager', 'transport_staff', 'it_admin', 'support_staff',
    ];

    public function __construct(
        private readonly DashboardWidgetRegistry $widgets,
        private readonly PermissionChecker $permissions,
        private readonly TenantContext $context,
        private readonly UserPreferenceStore $preferences,
    ) {}

    /**
     * @return array{
     *     portal: string,
     *     scope_line: string,
     *     scope_date: CarbonInterface,
     *     widgets: list<array{key: string, title: string, url: string}>,
     *     onboarding_steps: list<array{key: string, label: string, completed: bool, href: string}>|null,
     *     roles: list<string>,
     *     active_role: string|null
     * }
     */
    public function compose(string $portal, Authenticatable $user): array
    {
        $roles = [];
        $activeRole = null;
        if ($portal !== 'platform' && $user instanceof User && $this->context->hasOrganization()) {
            $roles = $this->heldRoles($user);
            $remembered = $this->preferences->get($user, 'dashboard_role');
            $activeRole = is_string($remembered) && in_array($remembered, $roles, true)
                ? $remembered
                : ($roles[0] ?? null);
        }

        $cards = [];
        $onboardingSteps = null;
        foreach ($this->widgets->forPortal($portal) as $widget) {
            if (! $this->allowed($widget, $user, $activeRole)) {
                continue;
            }

            if ($widget->key() === 'organization.onboarding_checklist') {
                $payload = $widget->payload();
                $body = $payload['body'] ?? null;
                $steps = is_array($body) ? ($body['steps'] ?? null) : null;
                $onboardingSteps = [];
                if (is_array($steps)) {
                    foreach ($steps as $step) {
                        if (! is_array($step)) {
                            continue;
                        }
                        $onboardingSteps[] = [
                            'key' => (string) ($step['key'] ?? ''),
                            'label' => (string) ($step['label'] ?? ''),
                            'completed' => (bool) ($step['completed'] ?? false),
                            'href' => (string) ($step['href'] ?? '#'),
                        ];
                    }
                }

                continue;
            }

            $route = $portal === 'platform'
                ? 'platform.reporting.widgets.show'
                : 'app.reporting.widgets.show';

            $cards[] = [
                'key' => $widget->key(),
                'title' => __($widget->titleKey()),
                'url' => route($route, ['key' => $widget->key()]),
            ];
        }

        return [
            'portal' => $portal,
            'scope_line' => $this->scopeLine($portal),
            'scope_date' => now(),
            'widgets' => $cards,
            'onboarding_steps' => $onboardingSteps,
            'roles' => $roles,
            'active_role' => $activeRole,
        ];
    }

    private function allowed(DashboardWidget $widget, Authenticatable $user, ?string $activeRole): bool
    {
        if (! $widget->isVisible()) {
            return false;
        }

        $roles = $widget->roles();
        if ($roles !== [] && ($activeRole === null || ! in_array($activeRole, $roles, true))) {
            return false;
        }

        $permission = $widget->permission();
        if ($permission !== null && ! $this->permissions->can($user, $permission)) {
            return false;
        }

        return true;
    }

    private function scopeLine(string $portal): string
    {
        if ($portal === 'platform') {
            return __('reporting::screens.platform_scope');
        }

        $branchName = __('reporting::screens.all_branches');
        if ($this->context->activeBranchId !== null) {
            $branch = Branch::query()->find($this->context->activeBranchId);
            if ($branch !== null) {
                $branchName = $branch->name;
            }
        }

        return __('reporting::screens.scope_line', [
            'branch' => $branchName,
            'session' => __('reporting::screens.session_not_set'),
        ]);
    }

    /**
     * @return list<string>
     */
    private function heldRoles(User $user): array
    {
        $slugs = UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->with('role')
            ->get()
            ->map(static fn (UserRoleAssignment $assignment): string => (string) $assignment->role?->slug)
            ->filter(static fn (string $slug): bool => $slug !== '')
            ->all();

        $ordered = [];
        foreach (self::ROLE_PRECEDENCE as $slug) {
            if (in_array($slug, $slugs, true)) {
                $ordered[] = $slug;
            }
        }

        return $ordered;
    }
}
