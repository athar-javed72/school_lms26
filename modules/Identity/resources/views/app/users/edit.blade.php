@component('layouts.app', ['title' => __('identity::screens.users.edit')])
    <x-ui.page-header :title="__('identity::screens.users.edit')" />

    <form method="post" action="{{ route('app.identity.users.update', $user) }}" class="max-w-2xl space-y-4">
        @csrf
        @method('PUT')
        @include('identity::app.users.partials.form-fields', ['user' => $user, 'branches' => $branches])
        <x-ui.field :label="__('identity::screens.roles.reason')" for="reason">
            <x-ui.input name="reason" id="reason" />
        </x-ui.field>
        <x-ui.button type="submit" variant="primary">{{ __('ui.confirm') }}</x-ui.button>
    </form>
@endcomponent