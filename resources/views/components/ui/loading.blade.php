@props([
    'size' => 'md',
    'label' => null,
])

@php
    $sizeClasses = match ($size) {
        'sm' => 'size-4',
        'lg' => 'size-6',
        default => 'size-5',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 text-current']) }} role="status" aria-live="polite">
    <svg class="animate-spin shrink-0 {{ $sizeClasses }}" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
        <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
    </svg>
    @if ($label)
        <span class="text-sm">{{ $label }}</span>
    @else
        <span class="sr-only">{{ __('ui.loading') }}</span>
    @endif
</span>
