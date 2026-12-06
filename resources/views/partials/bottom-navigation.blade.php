@props([
    'portal' => 'guardian',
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
    $items = array_slice($registry->forPortal($portal, $isEntitled, $hasPermission), 0, 5);
    $gridColsClass = match (count($items)) {
        2 => 'grid-cols-2',
        3 => 'grid-cols-3',
        4 => 'grid-cols-4',
        5 => 'grid-cols-5',
        default => 'grid-cols-1',
    };
@endphp

<nav
    aria-label="{{ __('ui.bottom_navigation') }}"
    class="fixed inset-x-0 bottom-0 z-30 h-16 border-t border-border bg-surface lg:hidden"
>
    <ul class="mx-auto grid h-full max-w-[var(--container-portal)] {{ $gridColsClass }} items-center px-1">
        @foreach ($items as $item)
            @php
                $isActive = \Illuminate\Support\Facades\Route::currentRouteName() === $item->route;
                $href = \Illuminate\Support\Facades\Route::has($item->route) ? route($item->route) : '#';
                $iconName = filled($item->icon) ? $item->icon : 'home';
            @endphp
            <li>
                <a
                    href="{{ $href }}"
                    @if ($isActive) aria-current="page" @endif
                    class="flex min-h-11 min-w-11 flex-col items-center justify-center gap-0.5 rounded-md px-1 py-1 text-xs font-medium {{ $isActive ? 'text-primary-text' : 'text-ink-muted hover:text-ink' }}"
                >
                    <x-ui.icon :name="$iconName" size="size-5" />
                    <span class="truncate max-w-full">{{ __($item->labelKey) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
