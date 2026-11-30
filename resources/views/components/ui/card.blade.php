@props([
    'title' => null,
    'padding' => 'default',
    'variant' => 'default',
])

@php
    $variantClasses = match ($variant) {
        'muted' => 'bg-surface-muted border-border',
        'interactive' => 'bg-surface border-border shadow-sm hover:border-border-strong transition-colors duration-120',
        default => 'bg-surface border-border shadow-sm',
    };

    $bodyPadding = match ($padding) {
        'none' => '',
        'compact' => 'p-4',
        default => 'p-4 md:p-6',
    };
@endphp

<section {{ $attributes->merge(['class' => "min-w-0 rounded-lg border {$variantClasses}"]) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3 md:px-6">
            @if ($title)
                <h2 class="text-lg font-semibold text-ink">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </header>
    @endif

    <div class="{{ $bodyPadding }}">
        {{ $slot }}
    </div>
</section>
