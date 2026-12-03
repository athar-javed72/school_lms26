@component('layouts.auth', ['title' => __('identity::auth.otp.verify_title')])
    <h2 class="text-lg font-semibold text-ink">{{ __('identity::auth.otp.verify_heading') }}</h2>

    @if (session('status'))
        <x-ui.alert tone="success" class="mt-4">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="post" action="{{ route('auth.otp.verify') }}" class="mt-6 space-y-4">
        @csrf
        <x-ui.input name="destination" type="text" :value="old('destination', $destination)" :label="__('identity::auth.otp.destination')" required />
        <x-ui.input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" :label="__('identity::auth.otp.code')" required />
        <x-ui.input name="password" type="password" :label="__('identity::auth.otp.new_password')" required />
        <x-ui.input name="password_confirmation" type="password" :label="__('identity::auth.otp.confirm_password')" required />
        <div class="flex items-center gap-2">
            <input type="checkbox" name="login_after" value="1" id="login_after" class="rounded border-border-strong" checked>
            <label for="login_after" class="text-sm text-ink-muted">{{ __('identity::auth.otp.login_after') }}</label>
        </div>
        @error('code')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        <x-ui.button type="submit" variant="primary" class="w-full">{{ __('identity::auth.otp.activate') }}</x-ui.button>
    </form>
@endcomponent