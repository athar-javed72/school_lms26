@component('layouts.auth', ['title' => __('identity::auth.password_reset.request_title')])
    <h2 class="text-lg font-semibold text-ink">{{ __('identity::auth.password_reset.request_heading') }}</h2>

    @if (session('status'))
        <x-ui.alert tone="success" class="mt-4">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="post" action="{{ route('auth.password.request') }}" class="mt-6 space-y-4">
        @csrf
        <x-ui.input name="identifier" type="text" :label="__('identity::auth.login.identifier')" required />
        <x-ui.button type="submit" variant="primary" class="w-full">{{ __('identity::auth.password_reset.send') }}</x-ui.button>
    </form>
@endcomponent