@php $routePrefix = $portal.'.identity'; @endphp
@component('layouts.app', ['title' => __('identity::screens.password.title')])
    <x-ui.page-header :title="__('identity::screens.password.title')" />

    @if ($mustChange)
        <x-ui.alert tone="warning" class="mb-4">{{ __('identity::screens.password.must_change') }}</x-ui.alert>
    @endif

    <form method="post" action="{{ route($routePrefix.'.password.update') }}" class="max-w-lg space-y-4">
        @csrf
        @method('PUT')

        <x-ui.field :label="__('identity::screens.password.current')" for="current_password" required>
            <x-ui.input name="current_password" type="password" id="current_password" required />
        </x-ui.field>

        <x-ui.field :label="__('identity::screens.password.new')" for="password" required>
            <x-ui.input name="password" type="password" id="password" required />
        </x-ui.field>

        <x-ui.field :label="__('identity::screens.password.confirm')" for="password_confirmation" required>
            <x-ui.input name="password_confirmation" type="password" id="password_confirmation" required />
        </x-ui.field>

        <label class="flex items-center gap-2 text-sm text-ink-muted">
            <input type="checkbox" name="logout_other_sessions" value="1" class="rounded border-border-strong">
            {{ __('identity::screens.password.logout_others') }}
        </label>

        <x-ui.button type="submit" variant="primary">{{ __('identity::screens.password.submit') }}</x-ui.button>
    </form>
@endcomponent