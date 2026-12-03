@component('layouts.auth', ['title' => __('identity::auth.two_factor.challenge_title')])
    <h2 class="text-lg font-semibold text-ink">{{ __('identity::auth.two_factor.challenge_heading') }}</h2>

    <form method="post" action="{{ route(request()->routeIs('auth.platform.*') ? 'auth.platform.two_factor.challenge.verify' : 'auth.two_factor.challenge.verify') }}" class="mt-6 space-y-4">
        @csrf
        <x-ui.input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" :label="__('identity::auth.two_factor.code')" />
        <x-ui.input name="recovery_code" type="text" :label="__('identity::auth.two_factor.recovery_code')" />
        @error('code')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        <x-ui.button type="submit" variant="primary" class="w-full">{{ __('identity::auth.two_factor.verify') }}</x-ui.button>
    </form>
@endcomponent