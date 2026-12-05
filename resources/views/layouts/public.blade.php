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
<body class="min-h-screen flex flex-col bg-canvas text-ink antialiased">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-80 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-ink focus:shadow-lg"
    >
        {{ __('ui.skip_to_content') }}
    </a>

    @isset($banner)
        {{ $banner }}
    @endisset

    <header data-topbar class="border-b border-border bg-surface">
        <div class="mx-auto flex h-14 max-w-[var(--container-app)] items-center justify-between gap-4 px-4 md:px-6 lg:px-8">
            @isset($brand)
                {{ $brand }}
            @else
                <span class="text-base font-semibold text-ink">{{ config('darsora.product_name') }}</span>
            @endisset

            @isset($topbarActions)
                <div class="flex items-center gap-2">
                    {{ $topbarActions }}
                </div>
            @endisset
        </div>
    </header>

    <main id="main-content" class="mx-auto w-full max-w-[var(--container-app)] flex-1 p-4 md:p-6 lg:p-8">
        {{ $slot }}
    </main>

    <footer class="border-t border-border bg-surface px-4 py-4 text-center text-xs text-ink-muted">
        {{ __('ui.powered_by', ['product' => config('darsora.product_name')]) }}
    </footer>

    @include('partials.toasts')
</body>
</html>
