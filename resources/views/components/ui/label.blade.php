@props([
    'for' => null,
    'required' => false,
])

<label
    @if ($for) for="{{ $for }}" @endif
    {{ $attributes->merge(['class' => 'flex max-w-full min-w-0 flex-wrap items-center gap-1 text-sm font-medium text-ink']) }}
>
    <span class="min-w-0 break-words">{{ $slot }}</span>
    @if ($required)
        <span class="shrink-0 text-danger-text" aria-hidden="true">*</span>
    @endif
</label>
