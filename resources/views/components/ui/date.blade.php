@props([
    'value' => null,
    'format' => 'date',
    'timezone' => 'Asia/Karachi',
])

@php
    $formatted = \Modules\Core\Services\Formatting::date(
        $value,
        (string) $format,
        $timezone ? (string) $timezone : null,
    );
    $direction = \Modules\Core\Services\Formatting::dateDirection((string) $format);
@endphp

@if ($value === null || $value === '')
    <span {{ $attributes->merge(['class' => 'text-ink-subtle']) }}>{{ $formatted }}</span>
@else
    <bdi dir="{{ $direction }}" {{ $attributes->merge(['class' => 'font-numeric tabular-nums whitespace-nowrap']) }}>{{ $formatted }}</bdi>
@endif
