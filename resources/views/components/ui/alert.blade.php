@props([
    'tone' => 'info',
    'title' => null,
    'dismissable' => false,
])

@php
    $toneConfig = match ($tone) {
        'success' => ['classes' => 'border-success-border bg-success-tint text-success-on-tint', 'icon' => 'check-circle'],
        'warning' => ['classes' => 'border-warning-border bg-warning-tint text-warning-on-tint', 'icon' => 'alert-triangle'],
        'danger' => ['classes' => 'border-danger-border bg-danger-tint text-danger-on-tint', 'icon' => 'x-circle'],
        default => ['classes' => 'border-info-border bg-info-tint text-info-on-tint', 'icon' => 'info'],
    };
@endphp

<div
    @if ($dismissable) x-data="dismissible" x-show="isVisible" @endif
    role="{{ $tone === 'danger' ? 'alert' : 'status' }}"
    {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-lg border p-4 text-sm {$toneConfig['classes']}"]) }}
>
    <x-ui.icon :name="$toneConfig['icon']" size="size-5" class="mt-0.5" />

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div class="{{ $title ? 'mt-1' : '' }}">
            {{ $slot }}
        </div>
    </div>

    @if ($dismissable)
        <button
            type="button"
            x-on:click="dismiss"
            class="inline-flex size-8 items-center justify-center rounded-md opacity-80 hover:opacity-100"
            aria-label="{{ __('ui.dismiss') }}"
        >
            <x-ui.icon name="x" size="size-4" />
        </button>
    @endif
</div>
