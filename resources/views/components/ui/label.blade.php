@props([
    'for' => null,
    'required' => false,
])

<label
    @if ($for) for="{{ $for }}" @endif
    {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-sm font-medium text-ink']) }}
>
    <span>{{ $slot }}</span>
    @if ($required)
        <span class="text-danger-text" aria-hidden="true">*</span>
    @endif
</label>
