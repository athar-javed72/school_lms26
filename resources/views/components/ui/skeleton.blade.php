@props([
    'lines' => 3,
    'shape' => 'text',
])

<div {{ $attributes->merge(['class' => 'animate-pulse space-y-2']) }} aria-hidden="true">
    @if ($shape === 'tile')
        <div class="rounded-lg border border-border bg-surface p-4 space-y-3">
            <div class="h-3.5 w-1/3 rounded-sm bg-surface-muted"></div>
            <div class="h-8 w-1/2 rounded-sm bg-surface-muted"></div>
            <div class="h-3 w-2/3 rounded-sm bg-surface-muted"></div>
        </div>
    @elseif ($shape === 'row')
        @for ($i = 0; $i < (int) $lines; $i++)
            <div class="flex items-center gap-4 rounded-md border border-border bg-surface px-4 py-3">
                <div class="size-8 rounded-full bg-surface-muted shrink-0"></div>
                <div class="h-4 flex-1 rounded-sm bg-surface-muted"></div>
                <div class="h-4 w-24 rounded-sm bg-surface-muted"></div>
                <div class="h-5 w-16 rounded-full bg-surface-muted"></div>
            </div>
        @endfor
    @else
        @for ($i = 0; $i < (int) $lines; $i++)
            <div class="h-4 rounded-sm bg-surface-muted {{ $i === (int) $lines - 1 ? 'w-3/4' : 'w-full' }}"></div>
        @endfor
    @endif
</div>
