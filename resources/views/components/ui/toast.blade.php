@props([
    'tone' => 'info',
    'timeout' => 5000,
    'title' => null,
    'message' => null,
])

@php
    $toneConfig = match ($tone) {
        'success' => ['classes' => 'border-success-border bg-success-tint text-success-on-tint', 'icon' => 'check-circle'],
        'warning' => ['classes' => 'border-warning-border bg-warning-tint text-warning-on-tint', 'icon' => 'alert-triangle'],
        'danger' => ['classes' => 'border-danger-border bg-danger-tint text-danger-on-tint', 'icon' => 'x-circle'],
        default => ['classes' => 'border-info-border bg-info-tint text-info-on-tint', 'icon' => 'info'],
    };
    $liveMode = $tone === 'danger' ? 'assertive' : 'polite';
@endphp

<div
    x-data="dismissible"
    x-show="isVisible"
    data-timeout="{{ (int) $timeout }}"
    role="status"
    aria-live="{{ $liveMode }}"
    {{ $attributes->merge(['class' => "pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border p-4 shadow-lg {$toneConfig['classes']}"]) }}
>
    <x-ui.icon :name="$toneConfig['icon']" size="size-5" class="mt-0.5" />

    <div class="min-w-0 flex-1 text-sm">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <p class="{{ $title ? 'mt-0.5' : '' }}">{{ $message ?? $slot }}</p>
    </div>

    <button
        type="button"
        x-on:click="dismiss"
        class="inline-flex size-8 items-center justify-center rounded-md opacity-80 hover:opacity-100"
        aria-label="{{ __('ui.dismiss') }}"
    >
        <x-ui.icon name="x" size="size-4" />
    </button>
</div>
