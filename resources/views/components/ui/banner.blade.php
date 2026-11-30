@props([
    'tone' => 'info',
])

@php
    $config = match ($tone) {
        'impersonation' => [
            'classes' => 'bg-warning-tint text-warning-on-tint border-warning-border',
            'icon' => 'alert-triangle',
            'defaultText' => __('ui.banners.impersonation'),
        ],
        'period-locked' => [
            'classes' => 'bg-warning-tint text-warning-on-tint border-warning-border',
            'icon' => 'lock',
            'defaultText' => __('ui.banners.period_locked'),
        ],
        'offline', 'maintenance', 'warning' => [
            'classes' => 'bg-warning-tint text-warning-on-tint border-warning-border',
            'icon' => 'alert-triangle',
            'defaultText' => $tone === 'offline' ? __('ui.banners.offline') : __('ui.banners.maintenance'),
        ],
        'all-branches' => [
            'classes' => 'bg-info-tint text-info-on-tint border-info-border',
            'icon' => 'info',
            'defaultText' => __('ui.banners.all_branches'),
        ],
        default => [
            'classes' => 'bg-info-tint text-info-on-tint border-info-border',
            'icon' => 'info',
            'defaultText' => '',
        ],
    };
@endphp

<div role="region" aria-label="{{ $tone }}" {{ $attributes->merge(['class' => "z-20 border-b px-4 py-2.5 text-sm {$config['classes']}"]) }}>
    <div class="mx-auto flex max-w-[var(--container-app)] flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
            <x-ui.icon :name="$config['icon']" size="size-4" />
            <span>{{ trim((string) $slot) !== '' ? $slot : $config['defaultText'] }}</span>
        </div>

        @isset($actions)
            <div class="flex items-center gap-2">
                {{ $actions }}
            </div>
        @endisset
    </div>
</div>
