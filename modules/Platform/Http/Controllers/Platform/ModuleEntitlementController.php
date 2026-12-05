<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Models\Organization;
use Modules\Platform\Actions\OverrideModuleEntitlement;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\OrganizationModule;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\PlanModule;
use Modules\Platform\Services\EntitlementService;

final class ModuleEntitlementController extends Controller
{
    public function edit(?Organization $organization, EntitlementService $entitlements): View
    {
        Gate::authorize('platform.module_entitlement.view');

        $planKeys = [];
        if ($organization instanceof Organization) {
            $subscription = OrganizationSubscription::query()
                ->where('organization_id', $organization->id)
                ->latest('id')
                ->first();
            if ($subscription instanceof OrganizationSubscription) {
                $planKeys = PlanModule::query()->where('plan_id', $subscription->plan_id)->pluck('module_key')->all();
            }
        }

        return view('platform::platform.entitlements.edit', [
            'organization' => $organization,
            'organizations' => Organization::query()->orderBy('display_name')->limit(100)->get(),
            'modules' => $this->modules(),
            'overrides' => $organization instanceof Organization
                ? OrganizationModule::query()->where('organization_id', $organization->id)->get()->keyBy('module_key')
                : collect(),
            'planKeys' => $planKeys,
            'enabled' => $organization instanceof Organization
                ? $entitlements->enabledModules((int) $organization->id)
                : [],
        ]);
    }

    public function update(Request $request, Organization $organization, OverrideModuleEntitlement $action, EntitlementService $entitlements): RedirectResponse
    {
        Gate::authorize('platform.module_entitlement.update');

        $data = $request->validate([
            'module_key' => ['required', 'string', 'max:40'],
            'is_enabled' => ['required', 'boolean'],
            'ends_on' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $warnings = $action->execute(
            organizationId: (int) $organization->id,
            actorId: $this->actorId(),
            moduleKey: $data['module_key'],
            isEnabled: (bool) $data['is_enabled'],
            endsOn: $data['ends_on'] ?? null,
            reason: $data['reason'],
        );

        $message = __('platform::screens.entitlements.saved');
        if ($warnings !== []) {
            $message .= ' '.implode(', ', $entitlements->dependencyWarnings($data['module_key'], (bool) $data['is_enabled']));
        }

        return redirect()
            ->route('platform.platform.module_entitlements.edit', $organization)
            ->with('toast', $message);
    }

    /**
     * @return list<array{key: string, tier: string}>
     */
    private function modules(): array
    {
        /** @var array<string, array{tier?: string}> $manifest */
        $manifest = config('modules', []);
        $rows = [];
        foreach ($manifest as $key => $meta) {
            $rows[] = ['key' => $key, 'tier' => (string) ($meta['tier'] ?? 'standard')];
        }

        return $rows;
    }
}
