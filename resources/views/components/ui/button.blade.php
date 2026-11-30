@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'iconEnd' => null,
    'loading' => false,
    'disabled' => false,
    'reason' => null,
    'href' => null,
    'type' => 'button',
])

@php
    $isDisabled = (bool) $disabled || (bool) $loading;

    $variantClasses = match ($variant) {
        'secondary' => 'bg-surface text-ink border border-border-strong shadow-xs hover:bg-surface-muted',
        'ghost' => 'bg-transparent text-ink border border-transparent hover:bg-surface-muted',
        'danger' => 'bg-danger text-ink-inverse border border-transparent shadow-xs hover:bg-danger-strong',
        'link' => 'bg-transparent text-primary-text border border-transparent hover:underline px-1',
        default => 'bg-primary text-ink-inverse border border-transparent shadow-xs hover:bg-primary-strong',
    };

    $sizeClasses = match ($size) {
        'sm' => 'min-h-8 px-3 py-1 text-sm gap-1.5',
        'lg' => 'min-h-12 px-5 py-2.5 text-base gap-2',
        default => 'min-h-11 md:min-h-10 px-4 py-2 text-base md:text-sm gap-2',
    };

    $iconSize = $size === 'sm' ? 'size-4' : 'size-5';

    $disabledClasses = $isDisabled ? 'opacity-55 cursor-not-allowed pointer-events-none' : 'cursor-pointer';

    $baseClasses = "inline-flex items-center justify-center rounded-md font-medium transition-colors duration-120 ease-[var(--ease-standard)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus {$variantClasses} {$sizeClasses} {$disabledClasses}";
@endphp

@if ($reason && $disabled)
    <span class="inline-flex flex-col items-start gap-1">
@endif

@if ($href && ! $isDisabled)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $baseClasses]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" :size="$iconSize" />
        @endif
        <span>{{ $slot }}</span>
        @if ($iconEnd)
            <x-ui.icon :name="$iconEnd" :size="$iconSize" />
        @endif
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($isDisabled) disabled aria-disabled="true" @endif
        @if ($loading) aria-busy="true" @endif
        @if ($reason && $disabled) title="{{ $reason }}" @endif
        {{ $attributes->merge(['class' => $baseClasses]) }}
    >
        @if ($loading)
            <x-ui.loading :size="$size === 'sm' ? 'sm' : 'md'" />
        @elseif ($icon)
            <x-ui.icon :name="$icon" :size="$iconSize" />
        @endif

        <span>{{ $slot }}</span>

        @if ($iconEnd && ! $loading)
            <x-ui.icon :name="$iconEnd" :size="$iconSize" />
        @endif
    </button>
@endif

@if ($reason && $disabled)
        <span class="inline-flex items-center gap-1 text-xs text-ink-muted" role="note">
            <x-ui.icon name="lock" size="size-3.5" />
            <span>{{ $reason }}</span>
        </span>
    </span>
@endif
