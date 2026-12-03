@component('layouts.auth', ['title' => __('identity::auth.otp.request_title')])
    <h2 class="text-lg font-semibold text-ink">{{ __('identity::auth.otp.request_heading') }}</h2>
    <p class="mt-2 text-sm text-ink-muted">{{ __('identity::auth.otp.request_help') }}</p>

    <form method="post" action="{{ route('auth.otp.request') }}" class="mt-6 space-y-4">
        @csrf
        <x-ui.input name="destination" type="text" inputmode="tel" :label="__('identity::auth.otp.destination')" required />
        <x-ui.button type="submit" variant="primary" class="w-full">{{ __('identity::auth.otp.send') }}</x-ui.button>
    </form>
@endcomponent