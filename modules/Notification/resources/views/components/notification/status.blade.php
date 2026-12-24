@props([
    'status',
])

{{-- Dispatch status pill: queued info, sent/delivered success, failed danger, held warning (SCR-NTF-008). --}}
@php
    $statusIcon = match ($status->tone()) {
        'success' => 'check-circle',
        'danger' => 'x-circle',
        'warning' => 'clock',
        'info' => 'clock',
        default => 'circle-slash',
    };
@endphp

<x-ui.badge :tone="$status->tone()">
    <span class="inline-flex items-center gap-1">
        <x-ui.icon :name="$statusIcon" size="size-3.5" />
        <span>{{ $status->label() }}</span>
    </span>
</x-ui.badge>
