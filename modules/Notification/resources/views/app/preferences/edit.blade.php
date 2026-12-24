@component('layouts.app', ['title' => __('notification::screens.preferences.title')])
    <x-notification.preferences-form :groups="$groups" :has-mutable="$hasMutable" :opt-outs="$optOuts" portal="app" />
@endcomponent
