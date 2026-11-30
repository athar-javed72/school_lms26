@props([
    'count' => null,
    'tone' => 'neutral',
])

@php
    $toneClasses = match ($tone) {
        'primary' => 'bg-primary-tint text-primary-on-tint border-primary-border',
        'secondary' => 'bg-secondary-tint text-secondary-on-tint border-secondary-border',
        'accent' => 'bg-accent-tint text-accent-on-tint border-accent-border',
        'success' => 'bg-success-tint text-success-on-tint border-success-border',
        'warning' => 'bg-warning-tint text-warning-on-tint border-warning-border',
        'danger' => 'bg-danger-tint text-danger-on-tint border-danger-border',
        'info' => 'bg-info-tint text-info-on-tint border-info-border',
        default => 'bg-surface-muted text-ink-muted border-border',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium leading-4 {$toneClasses}"]) }}>
    @if ($count !== null)
        @number($count)
    @else
        {{ $slot }}
    @endif
</span>
