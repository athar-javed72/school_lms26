@props([
    'status' => null,
    'enum' => null,
    'label' => null,
    'variant' => 'tint',
])

@php
    $target = $enum ?? $status ?? 'draft';
    $resolved = \Modules\Core\Support\StatusTone::resolve($target, $label ? (string) $label : null);
    $role = $resolved['role'];

    $solidClasses = match ($role) {
        'primary' => 'bg-primary text-ink-inverse border-transparent',
        'secondary' => 'bg-secondary text-ink-inverse border-transparent',
        'success' => 'bg-success text-ink-inverse border-transparent',
        'warning' => 'bg-warning text-ink-inverse border-transparent',
        'danger' => 'bg-danger text-ink-inverse border-transparent',
        'info' => 'bg-info text-ink-inverse border-transparent',
        default => 'bg-ink text-ink-inverse border-transparent',
    };

    $tintClasses = match ($role) {
        'primary' => 'bg-primary-tint text-primary-on-tint border-primary-border',
        'secondary' => 'bg-secondary-tint text-secondary-on-tint border-secondary-border',
        'success' => 'bg-success-tint text-success-on-tint border-success-border',
        'warning' => 'bg-warning-tint text-warning-on-tint border-warning-border',
        'danger' => 'bg-danger-tint text-danger-on-tint border-danger-border',
        'info' => 'bg-info-tint text-info-on-tint border-info-border',
        default => 'bg-surface-muted text-ink-muted border-border',
    };

    $pillClasses = $variant === 'solid' ? $solidClasses : $tintClasses;
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium leading-4 whitespace-nowrap {$pillClasses}"]) }}>
    <x-ui.icon :name="$resolved['icon']" size="size-4" />
    <span>{{ $resolved['label'] }}</span>
</span>
