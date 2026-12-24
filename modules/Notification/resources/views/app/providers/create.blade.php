@component('layouts.app', ['title' => __('notification::screens.providers.create_title')])
    <x-ui.page-header
        :title="__('notification::screens.providers.create_title')"
        :breadcrumbs="[
            ['label' => __('notification::screens.providers.title'), 'href' => route('app.notification.providers.index')],
            ['label' => __('notification::screens.providers.create_title')],
        ]"
    />

    <div class="mt-4">
        <x-notification.provider-form :drivers="$drivers" :action="route('app.notification.providers.store')" />
    </div>

    <p class="mt-6 max-w-3xl text-xs text-ink-muted">
        {{ __('notification::screens.providers.webhook_body') }}
        <span class="break-all font-mono" dir="ltr">{{ $webhookUrl }}</span>
    </p>
@endcomponent
