@component('layouts.app', ['title' => __('identity::screens.trusted_devices.title')])
    <x-ui.page-header :title="__('identity::screens.trusted_devices.title')" />
    <x-ui.empty-state
        :title="__('identity::screens.trusted_devices.empty_title')"
        :body="__('identity::screens.trusted_devices.empty_body')"
    />
@endcomponent