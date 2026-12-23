@props([
    'title' => null,
    'urduFont' => null,
])
@php
    $locale = app()->getLocale();
    $dir = $locale === 'ur' ? 'rtl' : 'ltr';
    $resolvedUrduFont = $urduFont ?? ($preferredUrduFont ?? config('ui.default_urdu_font', 'nastaliq'));
    $pageTitle = $title ? $title.' — '.config('darsora.product_name').' '.__('ui.platform_badge') : config('darsora.product_name').' '.__('ui.platform_badge');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $dir }}" data-urdu-font="{{ $resolvedUrduFont }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="correlation-id" content="{{ request()->attributes->get('correlation_id', '') }}">
    <title>{{ $pageTitle }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.accent-style')
</head>
<body class="min-h-screen bg-canvas text-ink antialiased" x-data="sidebar">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-80 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-ink focus:shadow-lg"
    >
        {{ __('ui.skip_to_content') }}
    </a>

    @isset($banner)
        {{ $banner }}
    @endisset

    <header data-topbar class="sticky top-0 z-20 bg-platform-bar text-ink-inverse border-b border-border">
        <div class="flex h-14 items-center justify-between gap-3 px-4 lg:px-6">
            <div class="flex items-center gap-3">
                <button
                    type="button"
                    x-on:click="toggleMobile"
                    class="inline-flex size-11 items-center justify-center rounded-md text-ink-inverse hover:bg-nav-active-bg lg:hidden"
                    aria-label="{{ __('ui.open_menu') }}"
                >
                    <x-ui.icon name="menu" size="size-5" />
                </button>

                <x-ui.badge tone="warning">{{ __('ui.platform_badge') }}</x-ui.badge>
                <span class="truncate text-base font-semibold">{{ config('darsora.product_name') }}</span>
            </div>

            <div class="flex items-center gap-2">
                @isset($topbarActions)
                    {{ $topbarActions }}
                @endisset
                <x-notification.bell portal="platform" :inverse="true" />
            </div>
        </div>
    </header>

    <div class="flex min-h-[calc(100vh-3.5rem)]">
        <aside
            class="fixed inset-y-0 start-0 z-30 w-[264px] flex-col bg-nav-bg text-nav-ink transition-transform duration-240 lg:static lg:flex"
            x-bind:class="isMobileOpen ? 'flex' : 'hidden lg:flex'"
        >
            @include('partials.navigation', ['portal' => 'platform'])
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
