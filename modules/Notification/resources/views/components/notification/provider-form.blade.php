@props([
    'provider' => null,
    'drivers' => ['http'],
    'configuredKeys' => [],
    'hasWebhookToken' => false,
    'action',
    'method' => 'POST',
])

@php
    $isEdit = $provider !== null;
    $checkboxClass = 'size-5 rounded border-border-strong text-primary focus-visible:outline-2 focus-visible:outline-focus';
    $credentialsExample = json_encode([
        'method' => 'POST',
        'url' => 'https://api.example.pk/sms/send',
        'format' => 'json',
        'auth' => ['type' => 'header', 'header' => 'X-Api-Key', 'value' => '…'],
        'fields' => ['to' => 'msisdn', 'body' => 'text', 'sender' => 'mask', 'unicode' => 'unicode'],
        'success' => ['http_status' => [200], 'json_path' => 'status', 'equals' => ['OK']],
        'message_id_path' => 'data.message_id',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
@endphp

<form method="post" action="{{ $action }}" class="max-w-3xl space-y-6" autocomplete="off">
    @csrf
    @if (strtoupper($method) !== 'POST')
        @method($method)
    @endif

    <x-ui.card :title="__('notification::screens.providers.section_details')">
        <div class="grid gap-4 md:grid-cols-2">
            <x-ui.field :label="__('notification::screens.providers.name')" for="name" required :error="$errors->first('name')">
                <x-ui.input id="name" name="name" :value="old('name', $provider?->name)" maxlength="100" required />
            </x-ui.field>

            <x-ui.field :label="__('notification::screens.providers.driver')" for="driver" required :error="$errors->first('driver')">
                <select id="driver" name="driver" required class="h-11 md:h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-base md:text-sm text-ink">
                    @foreach ($drivers as $driver)
                        <option value="{{ $driver }}" @selected(old('driver', $provider?->driver ?? 'http') === $driver)>
                            {{ __('notification::screens.providers.drivers.'.$driver) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field :label="__('notification::screens.providers.sender')" for="sender" :help="__('notification::screens.providers.sender_help')" :error="$errors->first('sender')">
                <x-ui.input id="sender" name="sender" :value="old('sender', $provider?->sender_id)" maxlength="20" dir="ltr" />
            </x-ui.field>

            <x-ui.field :label="__('notification::screens.providers.rate_limit')" for="rate_limit_per_minute" :help="__('notification::screens.providers.rate_limit_help')" :error="$errors->first('rate_limit_per_minute')">
                <x-ui.input id="rate_limit_per_minute" name="rate_limit_per_minute" type="number" min="1" max="6000" :value="old('rate_limit_per_minute', $provider?->rate_limit_per_minute)" />
            </x-ui.field>
        </div>

        <fieldset class="mt-4 flex flex-wrap gap-6">
            <legend class="sr-only">{{ __('notification::screens.providers.role') }}</legend>
            @foreach (['is_primary' => 'primary', 'is_fallback' => 'fallback', 'is_active' => 'active'] as $field => $labelKey)
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input
                        type="checkbox"
                        name="{{ $field }}"
                        value="1"
                        class="{{ $checkboxClass }}"
                        @checked((bool) old($field, $provider?->{$field} ?? ($field === 'is_active')))
                    >
                    <span>{{ __('notification::screens.providers.'.$labelKey) }}</span>
                </label>
            @endforeach
        </fieldset>
        <p class="mt-2 text-xs text-ink-muted">{{ __('notification::screens.providers.primary_help') }}</p>
    </x-ui.card>

    <x-ui.card :title="__('notification::screens.providers.section_credentials')">
        <x-ui.alert tone="info">{{ __('notification::screens.providers.credentials_write_only') }}</x-ui.alert>

        @if ($isEdit)
            <p class="mt-3 text-sm text-ink">
                {{ __('notification::screens.providers.configured_keys') }}:
                <span class="font-mono text-xs" dir="ltr">{{ $configuredKeys === [] ? '—' : implode(', ', $configuredKeys) }}</span>
            </p>
        @endif

        <x-ui.field
            class="mt-4"
            :label="__('notification::screens.providers.credentials_json')"
            for="credentials"
            :help="$isEdit ? __('notification::screens.providers.credentials_keep_help') : __('notification::screens.providers.credentials_help')"
            :error="$errors->first('credentials')"
        >
            <textarea
                id="credentials"
                name="credentials"
                rows="10"
                dir="ltr"
                spellcheck="false"
                autocomplete="off"
                placeholder="{{ $credentialsExample }}"
                class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 font-mono text-xs text-ink shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
            ></textarea>
        </x-ui.field>

        <x-ui.field
            class="mt-4"
            :label="__('notification::screens.providers.webhook_token')"
            for="webhook_token"
            :help="$hasWebhookToken ? __('notification::screens.providers.webhook_token_set') : __('notification::screens.providers.webhook_token_help')"
            :error="$errors->first('webhook_token')"
        >
            <x-ui.input id="webhook_token" name="webhook_token" type="password" autocomplete="new-password" minlength="16" maxlength="200" />
        </x-ui.field>
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button type="submit">{{ __('notification::screens.providers.save') }}</x-ui.button>
        <x-ui.button variant="ghost" :href="route('app.notification.providers.index')">{{ __('notification::screens.common.cancel') }}</x-ui.button>
    </div>
</form>
