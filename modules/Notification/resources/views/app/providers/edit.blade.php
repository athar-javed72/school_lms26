@component('layouts.app', ['title' => __('notification::screens.providers.edit_title')])
    <x-ui.page-header
        :title="$provider->name"
        :subtitle="__('notification::screens.providers.edit_title')"
        :breadcrumbs="[
            ['label' => __('notification::screens.providers.title'), 'href' => route('app.notification.providers.index')],
            ['label' => $provider->name],
        ]"
    />

    <div class="mt-4">
        <x-notification.provider-form
            :provider="$provider"
            :drivers="$drivers"
            :configured-keys="$configuredKeys"
            :has-webhook-token="$hasWebhookToken"
            :action="route('app.notification.providers.update', $provider->uuid)"
            method="PUT"
        />
    </div>

    <p class="mt-6 max-w-3xl text-xs text-ink-muted">
        {{ __('notification::screens.providers.webhook_body') }}
        <span class="break-all font-mono" dir="ltr">{{ $webhookUrl }}</span>
    </p>
@endcomponent
