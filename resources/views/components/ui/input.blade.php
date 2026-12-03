@props([
    'name' => null,
    'id' => null,
    'type' => 'text',
    'dir' => null,
    'inputmode' => null,
    'prefix' => null,
    'suffix' => null,
    'invalid' => false,
    'readonly' => false,
    'disabled' => false,
    'label' => null,
    'required' => false,
])

@php
    $resolvedId = $id ?? $name;
    $isPassword = $type === 'password';
    $ltrTypes = ['tel', 'email', 'url', 'number'];
    $resolvedDir = $dir ?? (in_array($type, $ltrTypes, true) ? 'ltr' : null);

    $stateClasses = match (true) {
        (bool) $invalid => 'border-danger ring-1 ring-danger bg-surface text-ink',
        (bool) $readonly => 'border-border-strong bg-surface-muted text-ink',
        (bool) $disabled => 'border-border bg-surface-muted text-ink-disabled cursor-not-allowed',
        default => 'border-border-strong bg-surface text-ink',
    };

    $inputPadding = trim(
        ($prefix ? 'ps-9 ' : 'ps-3 ')
        .($suffix || $isPassword ? 'pe-10 ' : 'pe-3 ')
    );
@endphp

<div @class(['flex w-full min-w-0 flex-col gap-1.5' => (bool) $label, 'w-full min-w-0' => ! $label])>
    @if ($label)
        <x-ui.label :for="$resolvedId" :required="$required">
            {{ $label }}
        </x-ui.label>
    @endif

    <div
        class="relative flex min-w-0 w-full items-center"
        @if ($isPassword) x-data="passwordReveal" @endif
    >
        @if ($prefix)
            <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-sm text-ink-muted">
                {{ $prefix }}
            </span>
        @endif

        <input
            @if ($resolvedId) id="{{ $resolvedId }}" @endif
            @if ($name) name="{{ $name }}" @endif
            @if ($isPassword)
                type="password"
                x-bind:type="inputType"
            @else
                type="{{ $type }}"
            @endif
            @if ($resolvedDir) dir="{{ $resolvedDir }}" @endif
            @if ($inputmode) inputmode="{{ $inputmode }}" @endif
            @if ($invalid) aria-invalid="true" @endif
            @if ($readonly) readonly @endif
            @if ($disabled) disabled @endif
            @if ($required) required @endif
            {{ $attributes->merge([
                'class' => "box-border max-w-full min-w-0 w-full h-11 md:h-10 rounded-md border py-2 text-base md:text-sm placeholder:text-ink-subtle shadow-xs transition-colors duration-120 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus {$stateClasses} {$inputPadding}",
            ]) }}
        />

        @if ($isPassword)
            <button
                type="button"
                x-on:click="toggle"
                class="absolute inset-y-0 end-0 flex items-center px-3 text-ink-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-focus rounded-e-md"
                aria-label="{{ __('ui.toggle_password') }}"
            >
                <span x-show="isHidden"><x-ui.icon name="eye" size="size-4" /></span>
                <span x-show="isVisible" x-cloak><x-ui.icon name="eye-off" size="size-4" /></span>
            </button>
        @elseif ($suffix)
            <span class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-3 text-sm text-ink-muted">
                {{ $suffix }}
            </span>
        @endif
    </div>
</div>
