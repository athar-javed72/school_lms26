@props([
    'title' => null,
    'urduFont' => null,
])
@php
    $locale = app()->getLocale();
    $dir = $locale === 'ur' ? 'rtl' : 'ltr';
    $resolvedUrduFont = $urduFont ?? config('ui.default_urdu_font', 'nastaliq');
    $pageTitle = $title ? $title.' — '.config('darsora.product_name') : config('darsora.product_name');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $dir }}" data-urdu-font="{{ $resolvedUrduFont }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    @vite(['resources/css/app.css', 'resources/css/print.css'])
</head>
<body class="bg-surface text-ink antialiased">
    <a
        href="#main-content"
        data-print-hide
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-80 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-ink"
    >
        {{ __('ui.skip_to_content') }}
    </a>

    @isset($banner)
        <div data-print-hide>
            {{ $banner }}
        </div>
    @endisset

    <main id="main-content" class="mx-auto w-full max-w-[var(--container-app)] p-4 md:p-6">
        {{ $slot }}
    </main>
</body>
</html>
