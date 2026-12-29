@props([
    'title' => null,
    'urduFont' => null,
    'portal' => 'app',
])
@php
    $locale = app()->getLocale();
    $dir = $locale === 'ur' ? 'rtl' : 'ltr';
    $resolvedUrduFont = $urduFont ?? ($preferredUrduFont ?? config('ui.default_urdu_font', 'nastaliq'));
    $pageTitle = $title ? $title.' — '.config('darsora.product_name') : config('darsora.product_name');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $dir }}" data-urdu-font="{{ $resolvedUrduFont }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="correlation-id" content="{{ request()->attributes->get('correlation_id', '') }}">
    <title>{{ $pageTitle }}</title>
    @vite(['resources/css/app.css', 'resources/css/print.css', 'resources/js/app.js'])
    @include('partials.accent-style')
</head>
<body class="min-h-screen bg-canvas text-ink antialiased" x-data="sidebar">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-80 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-ink focus:shadow-lg"
    >
        {{ __('ui.skip_to_content') }}
    </a>

    @if (! empty($chromeReadOnly))
        <x-ui.banner tone="warning">{{ __('core::errors.tenant_suspended') }}</x-ui.banner>
    @endif

    @if (! empty($chromeImpersonating))
        <x-ui.banner tone="impersonation">
            {{ $chromeImpersonationMessage }}
            <x-slot:actions>
                <form method="post" action="{{ route('app.platform.impersonation.end') }}">
                    @csrf
                    <x-ui.button type="submit" size="sm" variant="secondary">{{ __('organization::screens.end_session') }}</x-ui.button>
                </form>
            </x-slot:actions>
        </x-ui.banner>
    @endif

    @if (! empty($chromeAllBranches))
        <x-ui.banner tone="all-branches" />
    @endif

    <x-academic.session-banner />

    @foreach (($chromeAnnouncements ?? []) as $announcement)
        <x-ui.banner>
            {{ $announcement->title }}
            <x-slot:actions>
                <form method="post" action="{{ route('app.platform.announcements.dismiss', $announcement->uuid) }}">
                    @csrf
                    <x-ui.button type="submit" size="sm" variant="secondary">{{ __('ui.dismiss') }}</x-ui.button>
                </form>
            </x-slot:actions>
        </x-ui.banner>
    @endforeach

    @isset($banner)
        {{ $banner }}
    @endisset

    <header data-topbar class="sticky top-0 z-20 border-b border-border bg-surface">
        <div class="flex h-14 items-center justify-between gap-3 px-4 lg:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <button
                    type="button"
                    x-on:click="toggleMobile"
                    class="inline-flex size-11 items-center justify-center rounded-md text-ink hover:bg-surface-muted lg:hidden"
                    aria-label="{{ __('ui.open_menu') }}"
                >
                    <x-ui.icon name="menu" size="size-5" />
                </button>

                @isset($brand)
                    {{ $brand }}
                @else
                    <span class="truncate text-base font-semibold text-ink">{{ config('darsora.product_name') }}</span>
                @endisset

                <div class="hidden min-w-0 items-center gap-2 border-s border-border ps-3 text-sm text-ink-muted md:flex">
                    @isset($scopeLine)
                        {{ $scopeLine }}
                    @else
                        <x-organization.branch-switcher />
                        <x-academic.session-switcher />
                    @endisset
                </div>
            </div>

            <div class="flex items-center gap-2">
                @isset($topbarActions)
                    {{ $topbarActions }}
                @endisset
                <x-notification.bell :portal="$portal" />
            </div>
        </div>

        <div class="flex min-h-9 flex-wrap items-center gap-2 border-t border-border bg-surface-muted px-4 py-1 text-xs text-ink-muted md:hidden">
            @isset($scopeLine)
                {{ $scopeLine }}
            @else
                <x-organization.branch-switcher />
                <x-academic.session-switcher />
            @endisset
        </div>
    </header>

    <div class="flex min-h-[calc(100vh-3.5rem)]">
        <div
            x-show="isMobileOpen"
            x-cloak
            x-on:click="closeMobile"
            class="fixed inset-0 z-30 bg-overlay lg:hidden"
            aria-hidden="true"
        ></div>

        <aside
            class="fixed inset-y-0 start-0 z-30 flex-col bg-nav-bg text-nav-ink transition-all duration-240 ease-[var(--ease-standard)] lg:static lg:flex"
            x-bind:class="isMobileOpen ? 'flex w-[264px]' : (isCollapsed ? 'hidden lg:flex lg:w-[72px]' : 'hidden lg:flex lg:w-[264px]')"
        >
            <div class="flex h-14 items-center justify-between border-b border-nav-active-bg px-3 lg:hidden">
                <span class="truncate text-sm font-semibold text-nav-ink">{{ config('darsora.product_name') }}</span>
                <button
                    type="button"
                    x-on:click="closeMobile"
                    class="inline-flex size-11 items-center justify-center rounded-md text-nav-ink hover:bg-nav-active-bg"
                    aria-label="{{ __('ui.close_menu') }}"
                >
                    <x-ui.icon name="x" size="size-5" />
                </button>
            </div>

            @include('partials.navigation', ['portal' => $portal])

            <div class="hidden border-t border-nav-active-bg p-3 lg:block">
                <button
                    type="button"
                    x-on:click="toggleCollapse"
                    class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-xs font-medium text-nav-ink-muted hover:bg-nav-active-bg hover:text-nav-ink"
                    aria-label="{{ __('ui.collapse_sidebar') }}"
                >
                    <x-ui.icon name="chevron-left" size="size-4" />
                    <span x-show="isExpanded">{{ __('ui.collapse_sidebar') }}</span>
                </button>
            </div>
        </aside>

        <main id="main-content" class="min-w-0 flex-1 p-4 md:p-6 lg:p-8">
            <div class="mx-auto w-full max-w-[var(--container-app)]">
                {{ $slot }}
            </div>
        </main>
    </div>

    @include('partials.toasts')
</body>
</html>
