@props([
    'title' => null,
    'organizationName' => null,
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
<body class="min-h-screen flex min-w-0 flex-col bg-canvas text-ink antialiased">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-80 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-ink focus:shadow-lg"
    >
        {{ __('ui.skip_to_content') }}
    </a>

    <div class="h-2 w-full bg-accent" aria-hidden="true"></div>

    @isset($banner)
        {{ $banner }}
    @endisset

    <main id="main-content" class="flex min-w-0 flex-1 flex-col items-center justify-center p-3 sm:p-6">
        <div class="w-full min-w-0 max-w-md space-y-6">
            <div class="min-w-0 space-y-2 text-center">
                @isset($logo)
                    <div class="flex justify-center">{{ $logo }}</div>
                @endisset

                <h1 class="break-words text-xl font-semibold text-ink">
                    {{ $organizationName ?? config('darsora.product_name') }}
                </h1>

                @isset($localeSwitch)
                    <div class="flex flex-wrap items-center justify-center gap-3 text-sm text-primary-text">
                        {{ $localeSwitch }}
                    </div>
                @endisset
            </div>

            <x-ui.card class="w-full min-w-0 overflow-hidden">
                {{ $slot }}
            </x-ui.card>

            <p class="break-words text-center text-xs text-ink-muted">
                {{ __('ui.powered_by', ['product' => config('darsora.product_name')]) }}
            </p>
        </div>
    </main>

    @include('partials.toasts')
</body>
</html>
