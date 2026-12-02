@props([
    'steps' => [],
    'current' => 1,
])

<ol class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between" aria-label="{{ __('ui.steps') }}">
    @foreach ($steps as $index => $step)
        @php
            $number = $index + 1;
            $active = $number === (int) $current;
            $done = $number < (int) $current;
        @endphp
        <li class="flex flex-1 items-center gap-3">
            <span
                @class([
                    'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                    'bg-accent text-on-accent' => $active,
                    'bg-success text-on-success' => $done,
                    'bg-surface-muted text-ink-muted' => ! $active && ! $done,
                ])
                aria-current="{{ $active ? 'step' : 'false' }}"
            >{{ $number }}</span>
            <span @class([
                'text-sm',
                'font-semibold text-ink' => $active,
                'text-ink-muted' => ! $active,
            ])>{{ $step }}</span>
        </li>
    @endforeach
</ol>