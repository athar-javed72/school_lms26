@props([
    'items' => [],
])

@if (! empty($items))
    <nav aria-label="{{ __('ui.breadcrumb') }}" {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-1.5 text-sm text-ink-muted']) }}>
        @foreach ($items as $index => $item)
            @if ($index > 0)
                <x-ui.icon name="chevron-right" size="size-4" class="text-ink-subtle" />
            @endif

            @if (! empty($item['href']) && $index < count($items) - 1)
                <a href="{{ $item['href'] }}" class="hover:text-ink hover:underline">
                    {{ $item['label'] }}
                </a>
            @else
                <span class="font-medium text-ink" @if ($index === count($items) - 1) aria-current="page" @endif>
                    {{ $item['label'] }}
                </span>
            @endif
        @endforeach
    </nav>
@endif
