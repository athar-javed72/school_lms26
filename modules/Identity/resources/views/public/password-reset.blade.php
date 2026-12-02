@component('layouts.auth', ['title' => __('identity::auth.password_reset.reset_title')])
    <h2 class="text-lg font-semibold text-ink">{{ __('identity::auth.password_reset.reset_heading') }}</h2>

    <form method="post" action="{{ route('auth.password.reset') }}" class="mt-6 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.input name="password" type="password" :label="__('identity::auth.otp.new_password')" required />
        <x-ui.input name="password_confirmation" type="password" :label="__('identity::auth.otp.confirm_password')" required />
        @error('password')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        <x-ui.button type="submit" variant="primary" class="w-full">{{ __('identity::auth.password_reset.submit') }}</x-ui.button>
    </form>
@endcomponent