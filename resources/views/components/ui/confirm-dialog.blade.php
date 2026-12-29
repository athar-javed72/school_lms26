@props([
    'level' => 1,
    'title',
    'description' => null,
    'reason' => null,
    'confirmText' => null,
    'confirmName' => null,
    'confirmLabel' => null,
    'cancelLabel' => null,
    'action' => null,
    'method' => 'POST',
    'open' => false,
    'minReasonLength' => 10,
])

@php
    $resolvedLevel = (int) $level;
    $resolvedConfirmLabel = $confirmLabel ?? __('ui.confirm');
    $resolvedCancelLabel = $cancelLabel ?? __('ui.cancel');
    $resolvedReasonLabel = $reason ?? __('ui.reason');
    $reasonFieldId = 'confirm_reason_'.\Illuminate\Support\Str::ulid();
    $typedFieldId = 'confirm_typed_'.\Illuminate\Support\Str::ulid();
@endphp

<div
    x-data="confirmDialog"
    data-open="{{ $open ? 'true' : 'false' }}"
    data-level="{{ $resolvedLevel }}"
    data-required-text="{{ (string) ($confirmText ?? '') }}"
    data-min-reason-length="{{ (int) $minReasonLength }}"
    x-on:keydown.escape.window="close"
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
        role="alertdialog"
        aria-modal="true"
        aria-label="{{ $title }}"
    >
        <div class="fixed inset-0 bg-overlay" x-on:click="close" aria-hidden="true"></div>

        <div class="relative z-10 w-full sm:max-w-[560px] bg-surface border border-border shadow-lg sm:rounded-xl">
            <header class="flex items-center justify-between gap-4 border-b border-border px-4 py-3 sm:px-6">
                <h2 class="text-lg font-semibold text-ink">{{ $title }}</h2>
                <button
                    type="button"
                    x-on:click="close"
                    class="inline-flex size-10 items-center justify-center rounded-md text-ink-muted hover:bg-surface-muted hover:text-ink"
                    aria-label="{{ __('ui.close') }}"
                >
                    <x-ui.icon name="x" size="size-5" />
                </button>
            </header>

            <form
                @if ($action) action="{{ $action }}" @endif
                method="{{ strtoupper($method) === 'GET' ? 'GET' : 'POST' }}"
                x-on:submit="onSubmit"
            >
                @if (! in_array(strtoupper($method), ['GET', 'POST'], true))
                    @method($method)
                @endif
                @if (strtoupper($method) !== 'GET')
                    @csrf
                @endif

                <div class="space-y-4 px-4 py-4 sm:px-6">
                    @if ($description)
                        <p class="text-sm text-ink-muted">{{ $description }}</p>
                    @endif

                    @if (trim((string) $slot) !== '')
                        <div class="rounded-md border border-border bg-surface-muted p-3 text-sm text-ink">
                            {{ $slot }}
                        </div>
                    @endif

                    @if ($resolvedLevel >= 2)
                        <div class="flex flex-col gap-1.5">
                            <x-ui.label :for="$reasonFieldId" :required="true">
                                {{ $resolvedReasonLabel }}
                            </x-ui.label>
                            <textarea
                                id="{{ $reasonFieldId }}"
                                name="reason"
                                rows="3"
                                required
                                minlength="{{ (int) $minReasonLength }}"
                                x-model="reason"
                                class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-base md:text-sm text-ink shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            ></textarea>
                            <p class="text-xs text-ink-muted" x-show="showReasonHint">
                                {{ __('ui.reason_hint', ['min' => (int) $minReasonLength]) }}
                            </p>
                        </div>
                    @endif

                    @if ($resolvedLevel >= 3 && $confirmText)
                        <div class="flex flex-col gap-1.5">
                            <x-ui.label :for="$typedFieldId" :required="true">
                                {{ __('ui.typed_confirmation_label', ['value' => $confirmText]) }}
                            </x-ui.label>
                            <input
                                id="{{ $typedFieldId }}"
                                @if ($confirmName) name="{{ $confirmName }}" @endif
                                type="text"
                                autocomplete="off"
                                required
                                x-model="typedText"
                                class="w-full h-11 md:h-10 rounded-md border border-border-strong bg-surface px-3 py-2 text-base md:text-sm text-ink shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            />
                        </div>
                    @endif
                </div>

                <footer class="flex flex-wrap items-center justify-end gap-3 border-t border-border bg-surface-muted px-4 py-3 sm:px-6 sm:rounded-b-xl">
                    <x-ui.button variant="secondary" type="button" x-on:click="close">
                        {{ $resolvedCancelLabel }}
                    </x-ui.button>
                    <x-ui.button
                        :variant="$resolvedLevel >= 2 ? 'danger' : 'primary'"
                        type="submit"
                        x-bind:disabled="cannotConfirm"
                    >
                        {{ $resolvedConfirmLabel }}
                    </x-ui.button>
                </footer>
            </form>
        </div>
    </div>
</div>
