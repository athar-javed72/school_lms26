@props([
    'portal' => 'app',
    'isEntitled' => null,
    'hasPermission' => null,
])

@php
    /** @var \Modules\Core\Contracts\Navigation\NavigationRegistry $registry */
    $registry = app(\Modules\Core\Contracts\Navigation\NavigationRegistry::class);
    $entitlements = app(\Modules\Core\Contracts\EntitlementChecker::class);
    $permissions = app(\Modules\Core\Contracts\Authorization\PermissionChecker::class);
    $context = app(\Modules\Core\Tenancy\TenantContext::class);
    $navUser = auth()->user();
    $isEntitled = $isEntitled ?? static function (string $moduleKey) use ($entitlements, $context): bool {
        if (! $context->hasOrganization()) {
            return true;
        }

        return $entitlements->isEnabled($context->requireOrganization(), $moduleKey);
    };
    $hasPermission = $hasPermission ?? static function (string $permission) use ($permissions, $navUser): bool {
        return $navUser !== null && $permissions->can($navUser, $permission);
    };
    $items = $registry->forPortal($portal, $isEntitled, $hasPermission);

    $grouped = [];
    foreach ($items as $item) {
        $grouped[$item->group][] = $item;
    }

    $groupOrder = ['home', 'my_work', 'students', 'academics', 'attendance', 'exams', 'learning', 'finance', 'people', 'communication', 'operations', 'reports', 'settings', 'platform'];
    $ordered = [];
    foreach ($groupOrder as $groupKey) {
        if (isset($grouped[$groupKey])) {
            $ordered[$groupKey] = $grouped[$groupKey];
            unset($grouped[$groupKey]);
        }
    }
    foreach ($grouped as $groupKey => $groupItems) {
        $ordered[$groupKey] = $groupItems;
    }
@endphp

<nav aria-label="{{ __('ui.main_navigation') }}" class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
    @foreach ($ordered as $groupKey => $groupItems)
        <div>
            @if ($groupKey !== 'home')
                <p
                    x-show="isExpanded"
                    class="px-3 pb-1.5 text-xs font-semibold text-nav-ink-muted"
                >
                    {{ __("ui.nav_groups.{$groupKey}") !== "ui.nav_groups.{$groupKey}" ? __("ui.nav_groups.{$groupKey}") : $groupKey }}
                </p>
            @endif

            <ul class="space-y-1">
                @foreach ($groupItems as $item)
                    @php
                        $isActive = \Illuminate\Support\Facades\Route::currentRouteName() === $item->route;
                        $href = \Illuminate\Support\Facades\Route::has($item->route) ? route($item->route) : '#';
                        $iconName = filled($item->icon) ? $item->icon : 'home';
                    @endphp
                    <li>
                        <a
                            href="{{ $href }}"
                            @if ($isActive) aria-current="page" @endif
                            class="group flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium transition-colors duration-120 {{ $isActive ? 'bg-nav-active-bg text-ink-inverse border-s-4 border-nav-indicator' : 'text-nav-ink hover:bg-nav-active-bg' }}"
                        >
                            <x-ui.icon :name="$iconName" size="size-5" />
                            <span x-show="isExpanded" class="truncate">{{ __($item->labelKey) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
