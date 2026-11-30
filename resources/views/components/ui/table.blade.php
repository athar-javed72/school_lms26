@props([
    'density' => 'comfortable',
    'caption' => null,
])

@php
    $rowDensity = $density === 'compact' ? 'py-2' : 'py-3';
@endphp

<div {{ $attributes->merge(['class' => 'w-full overflow-x-auto rounded-lg border border-border bg-surface shadow-xs']) }}>
    <table class="w-full border-collapse text-start text-sm text-ink" data-density="{{ $density }}">
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif

        @isset($head)
            <thead class="bg-surface-muted text-xs font-semibold text-ink-muted border-b border-border">
                {{ $head }}
            </thead>
        @endisset

        <tbody class="divide-y divide-border [&>tr]:darsora-table-row [&>tr>td]:px-4 [&>tr>td]:{{ $rowDensity }} [&>tr>td]:darsora-table-cell [&>tr]:hover:bg-surface-muted">
            {{ $slot }}
        </tbody>

        @isset($foot)
            <tfoot class="border-t border-border bg-surface-muted text-sm font-medium text-ink">
                {{ $foot }}
            </tfoot>
        @endisset
    </table>
</div>
