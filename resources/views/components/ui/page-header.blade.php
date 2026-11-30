@props([
    'title',
    'subtitle' => null,
    'breadcrumbs' => [],
])

<header {{ $attributes->merge(['class' => 'flex flex-col gap-3 pb-4 border-b border-border']) }}>
    @if (! empty($breadcrumbs))
        <x-ui.breadcrumb :items="$breadcrumbs" />
    @endif

    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="min-w-0">
            <h1 class="text-xl md:text-2xl font-semibold text-ink">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-1 text-sm text-ink-muted">{{ $subtitle }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center [&>*]:w-full sm:[&>*]:w-auto">
                {{ $actions }}
            </div>
        @endisset
    </div>
</header>
