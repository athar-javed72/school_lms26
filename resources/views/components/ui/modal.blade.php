@props([
    'size' => 'md',
    'title' => null,
    'dismissable' => true,
    'open' => false,
])

@php
    $sizeClasses = match ($size) {
        'sm' => 'sm:max-w-[400px]',
        'lg' => 'sm:max-w-[720px]',
        default => 'sm:max-w-[560px]',
    };
@endphp

<div
    x-data="modal"
    data-open="{{ $open ? 'true' : 'false' }}"
    data-dismissable="{{ $dismissable ? 'true' : 'false' }}"
    x-on:keydown.escape.window="onEscape"
    {{ $attributes }}
>
    @isset($trigger)
        <div x-on:click="show">
            {{ $trigger }}
        </div>
    @endisset

    <div
        x-show="isOpen"
        x-cloak
        x-trap.inert.noscroll="isOpen"
        class="fixed inset-0 z-60 flex items-end sm:items-center justify-center p-0 sm:p-4"
        role="dialog"
        aria-modal="true"
        @if ($title) aria-label="{{ $title }}" @endif
    >
        <div
            class="fixed inset-0 bg-overlay transition-opacity duration-240 ease-[var(--ease-standard)]"
            x-on:click="onBackdropClick"
            aria-hidden="true"
        ></div>

        <div class="relative z-10 flex w-full h-full sm:h-auto flex-col bg-surface border border-border shadow-lg sm:rounded-xl {{ $sizeClasses }} max-h-screen sm:max-h-[90vh]">
            <header class="flex items-center justify-between gap-4 border-b border-border px-4 py-3 sm:px-6">
                @if ($title)
                    <h2 class="text-lg font-semibold text-ink">{{ $title }}</h2>
                @else
                    <div></div>
                @endif

                @if ($dismissable)
                    <button
                        type="button"
                        x-on:click="close"
                        class="inline-flex size-10 items-center justify-center rounded-md text-ink-muted hover:bg-surface-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-focus"
                        aria-label="{{ __('ui.close') }}"
                    >
                        <x-ui.icon name="x" size="size-5" />
                    </button>
                @endif
            </header>

            <div class="flex-1 overflow-y-auto px-4 py-4 sm:px-6">
                {{ $slot }}
            </div>

            @isset($footer)
                <footer class="flex flex-wrap items-center justify-end gap-3 border-t border-border bg-surface-muted px-4 py-3 sm:px-6 sm:rounded-b-xl">
                    {{ $footer }}
                </footer>
            @endisset
        </div>
    </div>
</div>
