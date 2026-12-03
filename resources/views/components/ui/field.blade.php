@props([
    'label' => null,
    'for' => null,
    'help' => null,
    'error' => null,
    'required' => false,
    'inline' => false,
])

@php
    $fieldId = $for ?? 'field_'.\Illuminate\Support\Str::ulid();
    $helpId = $help ? "{$fieldId}_help" : null;
    $errorId = $error ? "{$fieldId}_error" : null;
    $describedBy = trim(implode(' ', array_filter([$helpId, $errorId])));
@endphp

<div {{ $attributes->merge(['class' => $inline ? 'flex min-w-0 w-full items-start justify-between gap-4' : 'flex min-w-0 w-full flex-col gap-1.5']) }}>
    @if ($label)
        <x-ui.label :for="$fieldId" :required="$required">
            {{ $label }}
        </x-ui.label>
    @endif

    <div class="min-w-0 w-full">
        {{ $slot }}
    </div>

    @if ($help)
        <p id="{{ $helpId }}" class="text-xs text-ink-muted">
            {{ $help }}
        </p>
    @endif

    @if ($error)
        <p id="{{ $errorId }}" class="inline-flex items-start gap-1.5 text-xs font-medium text-danger-text" role="alert">
            <x-ui.icon name="alert-triangle" size="size-4" class="mt-0.5" />
            <span>{{ $error }}</span>
        </p>
    @endif

    @if ($describedBy !== '')
        <span class="sr-only" data-field-described-by="{{ $describedBy }}"></span>
    @endif
</div>
