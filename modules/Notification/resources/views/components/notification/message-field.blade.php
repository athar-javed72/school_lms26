@props([
    'name',
    'id' => null,
    'label',
    'value' => '',
    'locale' => 'en',
    'samples' => [],
    'placeholders' => [],
    'sms' => false,
    'rows' => 4,
    'required' => false,
    'maxlength' => 5000,
    'help' => null,
    'error' => null,
])

@php
    $fieldId = $id ?? str_replace(['[', ']', '.'], ['_', '', '_'], $name);
    $isUrdu = $locale === 'ur';
    $fieldDir = $isUrdu ? 'rtl' : 'ltr';
@endphp

<div
    x-data="notificationMessageField"
    data-samples="{{ json_encode((object) $samples, JSON_UNESCAPED_UNICODE) }}"
    data-gsm-label="{{ __('notification::screens.message_field.gsm') }}"
    data-unicode-label="{{ __('notification::screens.message_field.unicode') }}"
    {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-2']) }}
>
    <x-ui.field :label="$label" :for="$fieldId" :required="$required" :help="$help" :error="$error">
        <textarea
            id="{{ $fieldId }}"
            name="{{ $name }}"
            rows="{{ (int) $rows }}"
            maxlength="{{ (int) $maxlength }}"
            lang="{{ $locale }}"
            dir="{{ $fieldDir }}"
            x-ref="input"
            x-model="value"
            @if ($required) required @endif
            @if ($error) aria-invalid="true" @endif
            @class([
                'w-full rounded-md border bg-surface px-3 py-2 text-base md:text-sm text-ink shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus',
                'border-danger' => (bool) $error,
                'border-border-strong' => ! $error,
            ])
        >{{ $value }}</textarea>
    </x-ui.field>

    @if ($placeholders !== [])
        <div class="flex flex-wrap items-center gap-1.5" dir="ltr">
            <span class="text-xs text-ink-muted">{{ __('notification::screens.message_field.insert') }}</span>
            @foreach ($placeholders as $placeholder)
                <button
                    type="button"
                    data-placeholder="{{ $placeholder }}"
                    x-on:click="insert"
                    class="rounded-md border border-border bg-surface-muted px-2 py-0.5 font-mono text-xs text-ink hover:border-border-strong focus-visible:outline-2 focus-visible:outline-focus"
                >{{ '{'.'{ '.$placeholder.' }'.'}' }}</button>
            @endforeach
        </div>
    @endif

    <div class="rounded-md border border-border bg-surface-muted p-3">
        <p class="text-xs font-medium text-ink-muted">{{ __('notification::screens.message_field.preview') }}</p>
        <p
            class="mt-1 whitespace-pre-line break-words text-sm text-ink"
            lang="{{ $locale }}"
            dir="{{ $fieldDir }}"
            x-text="preview"
        >{{ $value }}</p>

        @if ($sms)
            <p class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-muted" aria-live="polite">
                <span>{{ __('notification::screens.message_field.segments') }}: <strong class="text-ink" x-text="segments"></strong></span>
                <span>{{ __('notification::screens.message_field.characters') }}: <span x-text="length"></span></span>
                <span>{{ __('notification::screens.message_field.per_part') }}: <span x-text="perPart"></span></span>
                <span>{{ __('notification::screens.message_field.charset') }}: <span x-text="charset"></span></span>
            </p>
            <p class="mt-1 text-xs text-warning-text" x-show="isMultipart" x-cloak>
                {{ __('notification::screens.message_field.multipart_warning') }}
            </p>
        @endif
    </div>
</div>
