@component('layouts.platform', ['title' => __('notification::screens.preferences.title')])
    <x-notification.preferences-form :groups="$groups" :has-mutable="$hasMutable" :opt-outs="$optOuts" portal="platform">
        <x-ui.alert tone="warning" class="mt-4">
            {{ __('notification::screens.preferences.platform_note') }}
        </x-ui.alert>
    </x-notification.preferences-form>
@endcomponent
