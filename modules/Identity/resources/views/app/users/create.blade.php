@component('layouts.app', ['title' => __('identity::screens.users.create')])
    <x-ui.page-header :title="__('identity::screens.users.create')" />

    <form method="post" action="{{ route('app.identity.users.store') }}" class="max-w-2xl space-y-4">
        @csrf
        @include('identity::app.users.partials.form-fields', ['branches' => $branches])
        <x-ui.button type="submit" variant="primary">{{ __('ui.confirm') }}</x-ui.button>
    </form>
@endcomponent