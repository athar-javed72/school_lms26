@props([
    'amount',
    'currency' => null,
    'accountingNegative' => false,
    'southAsianGrouping' => false,
])

@php
    $formatted = \Modules\Core\Services\Formatting::money(
        $amount,
        $currency ? (string) $currency : null,
        (bool) $southAsianGrouping,
        (bool) $accountingNegative,
    );
@endphp

<bdi dir="ltr" {{ $attributes->merge(['class' => 'font-numeric tabular-nums whitespace-nowrap']) }}>{{ $formatted }}</bdi>
