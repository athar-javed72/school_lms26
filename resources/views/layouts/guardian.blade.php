@props([
    'title' => null,
    'urduFont' => null,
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
    @vite(['resources/css/app.css', 'resources/js/portal.js'])
    @include('partials.accent-style')
</head>
<body class="min-h-screen bg-canvas text-ink antialiased pb-20 lg:pb-8">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-80 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-ink focus:shadow-lg"
    >
        {{ __('ui.skip_to_content') }}
    </a>

    @isset($banner)
        {{ $banner }}
    @endisset

    <header data-topbar class="sticky top-0 z-20 border-b border-border bg-surface">
        <div class="h-1.5 bg-accent"></div>
        <div class="mx-auto flex h-14 max-w-[var(--container-portal)] items-center justify-between gap-3 px-4">
            <div class="min-w-0">
                @isset($brand)
                    {{ $brand }}
                @else
                    <span class="truncate text-base font-semibold text-ink">{{ config('darsora.product_name') }}</span>
                @endisset
            </div>

            <div class="flex items-center gap-2">
                @isset($topbarActions)
                    {{ $topbarActions }}
                @endisset
            </div>
        </div>

        @isset($childSwitcher)
            <div class="border-t border-border bg-accent-tint px-4 py-2">
                <div class="mx-auto flex max-w-[var(--container-portal)] items-center justify-between gap-2 text-sm text-accent-on-tint">
                    {{ $childSwitcher }}
                </div>
            </div>
        @endisset
    </header>

    <main id="main-content" class="mx-auto w-full max-w-[var(--container-portal)] p-4 md:py-6">
        {{ $slot }}
    </main>

    @include('partials.bottom-navigation', ['portal' => 'guardian'])
    @include('partials.toasts')
</body>
</html>
