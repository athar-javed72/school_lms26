@props([
    'variant' => 'empty',
    'icon' => null,
    'title' => null,
    'body' => null,
])

@php
    $defaults = match ($variant) {
        'filtered' => [
            'icon' => 'search',
            'title' => __('ui.empty_states.filtered_title'),
            'body' => __('ui.empty_states.filtered_body'),
        ],
        'scope' => [
            'icon' => 'lock',
            'title' => __('ui.empty_states.scope_title'),
            'body' => __('ui.empty_states.scope_body'),
        ],
        default => [
            'icon' => 'file-text',
            'title' => __('ui.empty_states.empty_title'),
            'body' => __('ui.empty_states.empty_body'),
        ],
    };

    $resolvedIcon = $icon ?? $defaults['icon'];
    $resolvedTitle = $title ?? $defaults['title'];
    $resolvedBody = $body ?? $defaults['body'];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-lg border border-border bg-surface px-6 py-10 text-center']) }} data-empty-variant="{{ $variant }}">
    @if ($variant !== 'filtered' || $icon)
        <div class="mb-3 inline-flex size-12 items-center justify-center rounded-full bg-surface-muted text-ink-muted">
            <x-ui.icon :name="$resolvedIcon" size="size-6" />
        </div>
    @endif

    <h3 class="text-base font-semibold text-ink">{{ $resolvedTitle }}</h3>
    <p class="mt-1 max-w-md text-sm text-ink-muted">{{ $resolvedBody }}</p>

    @isset($action)
        <div class="mt-4">
            {{ $action }}
        </div>
    @endisset
</div>
