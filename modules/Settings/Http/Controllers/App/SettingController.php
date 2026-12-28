<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Settings\Actions\UpdateSetting;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Enums\SettingType;
use Modules\Settings\Models\Setting;
use Modules\Settings\Services\SettingResolver;
use Modules\Settings\Support\SettingRegistry;

final class SettingController extends Controller
{
    public function __construct(
        private readonly SettingRegistry $registry,
        private readonly SettingResolver $resolver,
        private readonly PermissionChecker $permissions,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Setting::class);
        $scope = $this->scope($request);

        $categories = [];
        foreach ($this->registry->categories() as $category) {
            $overridden = 0;
            foreach ($this->registry->forCategory($category) as $definition) {
                if (! in_array($scope['type']->value, $definition->scopes, true)) {
                    continue;
                }
                if ($definition->type === SettingType::Json && $definition->formView === null) {
                    continue;
                }
                $resolved = $this->resolver->resolveAt($definition->key, $scope['type'], $scope['id']);
                if ($resolved->overridden) {
                    $overridden++;
                }
            }
            $categories[] = [
                'key' => $category,
                'overridden' => $overridden,
            ];
        }

        return view('settings::app.settings.index', [
            'categories' => $categories,
            'scope' => $scope,
            'institutions' => Institution::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function edit(Request $request, string $category): View
    {
        $this->authorize('viewAny', Setting::class);
        abort_unless(in_array($category, $this->registry->categories(), true), 404);
        $scope = $this->scope($request);

        $fields = [];
        foreach ($this->registry->forCategory($category) as $definition) {
            if (! in_array($scope['type']->value, $definition->scopes, true)) {
                continue;
            }
            if ($definition->type === SettingType::Json && $definition->formView === null) {
                continue;
            }
            $resolved = $this->resolver->resolveAt($definition->key, $scope['type'], $scope['id']);
            $fields[] = [
                'definition' => $definition,
                'resolved' => $resolved,
            ];
        }

        return view('settings::app.settings.edit', [
            'category' => $category,
            'fields' => $fields,
            'scope' => $scope,
            'institutions' => Institution::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, string $category, UpdateSetting $action): RedirectResponse
    {
        $this->authorize('update', Setting::class);
        abort_unless(in_array($category, $this->registry->categories(), true), 404);
        $scope = $this->scope($request);
        $this->assertMayEdit($scope['type']);

        $reason = $request->string('reason')->toString();
        $reason = $reason !== '' ? $reason : null;
        /** @var list<string> $reset */
        $reset = array_values(array_filter((array) $request->input('reset', []), 'is_string'));
        $userId = (int) $request->user()?->getAuthIdentifier();
        $submittedSettings = (array) $request->input('settings', []);

        foreach ($this->registry->forCategory($category) as $definition) {
            if (! in_array($scope['type']->value, $definition->scopes, true)) {
                continue;
            }
            if ($definition->type === SettingType::Json && $definition->formView === null) {
                continue;
            }
            if (in_array($definition->key, $reset, true)) {
                $action->reset($definition->key, $scope['type'], $scope['id'], $reason, $userId);

                continue;
            }
            if (! array_key_exists($definition->key, $submittedSettings) && $definition->type !== SettingType::Bool) {
                continue;
            }
            $value = $submittedSettings[$definition->key] ?? null;
            if ($definition->type === SettingType::Bool) {
                $value = filter_var($value, FILTER_VALIDATE_BOOL);
            }
            try {
                $action->execute($definition->key, $scope['type'], $scope['id'], $value, $reason, $userId);
            } catch (DomainRuleViolation $exception) {
                return back()->withInput()->with('toast', $exception->translatedMessage());
            }
        }

        return redirect()
            ->route('app.settings.settings.edit', ['category' => $category] + $scope['query'])
            ->with('toast', __('settings::screens.saved'));
    }

    /**
     * @return array{type: SettingScope, id: int, query: array<string, string>}
     */
    private function scope(Request $request): array
    {
        $type = SettingScope::tryFrom((string) $request->query('scope', 'organization')) ?? SettingScope::Organization;
        $organizationId = Tenancy::current()->requireOrganization();

        if ($type === SettingScope::Branch) {
            $branch = Branch::query()->where('uuid', (string) $request->query('scope_uuid', ''))->first();
            if ($branch === null) {
                $branch = Branch::query()->orderBy('name')->first();
            }
            abort_if($branch === null, 404);

            return [
                'type' => SettingScope::Branch,
                'id' => (int) $branch->id,
                'query' => ['scope' => 'branch', 'scope_uuid' => $branch->uuid],
                'label' => $branch->name,
            ];
        }

        if ($type === SettingScope::Institution) {
            $institution = Institution::query()->where('uuid', (string) $request->query('scope_uuid', ''))->first();
            if ($institution === null) {
                $institution = Institution::query()->orderBy('name')->first();
            }
            abort_if($institution === null, 404);

            return [
                'type' => SettingScope::Institution,
                'id' => (int) $institution->id,
                'query' => ['scope' => 'institution', 'scope_uuid' => $institution->uuid],
                'label' => $institution->name,
            ];
        }

        return [
            'type' => SettingScope::Organization,
            'id' => $organizationId,
            'query' => ['scope' => 'organization'],
            'label' => __('settings::screens.scopes.organization'),
        ];
    }

    private function assertMayEdit(SettingScope $scope): void
    {
        $user = auth()->user();
        if ($user === null || $scope === SettingScope::Branch) {
            return;
        }

        $visibility = $this->permissions->visibility($user, 'settings.setting.update');
        abort_if($visibility === VisibilityLevel::Branch, 403);
    }
}
