@php
    $routePrefix = ($platform ?? false) ? 'auth.platform' : 'auth';
    $urduFont = session('preferred_urdu_font', 'nastaliq');
@endphp
@component('layouts.auth', [
    'title' => __('identity::auth.login.title'),
    'organizationName' => $organizationName,
    'urduFont' => $urduFont,
])
    <x-slot:localeSwitch>
        <a href="?locale=en" class="underline-offset-2 hover:underline" @if(app()->getLocale() === 'en') aria-current="true" @endif>English</a>
        <span aria-hidden="true">·</span>
        <a href="?locale=ur" class="underline-offset-2 hover:underline" @if(app()->getLocale() === 'ur') aria-current="true" @endif>اردو</a>
    </x-slot:localeSwitch>

    <h2 class="break-words text-lg font-semibold text-ink">{{ __('identity::auth.login.heading') }}</h2>

    @if (session('status'))
        <x-ui.alert tone="success" class="mt-4">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="post" action="{{ route($routePrefix.'.login.store') }}" class="mt-6 space-y-4">
        @csrf

        <x-ui.input
            name="identifier"
            type="text"
            inputmode="email"
            :label="__('identity::auth.login.identifier')"
            :value="old('identifier')"
            :invalid="$errors->has('identifier')"
            required
            autofocus
        />
        @error('identifier')
            <p class="text-sm text-danger">{{ $message }}</p>
        @enderror

        <x-ui.input
            name="password"
            type="password"
            :label="__('identity::auth.login.password')"
            :invalid="$errors->has('password')"
            required
        />

        <div class="flex items-center gap-2">
            <input type="checkbox" name="remember" value="1" id="remember" class="rounded border-border-strong" @checked(old('remember'))>
            <label for="remember" class="text-sm text-ink-muted">{{ __('identity::auth.login.remember') }}</label>
        </div>

        <x-ui.button type="submit" variant="primary" class="w-full">{{ __('identity::auth.login.submit') }}</x-ui.button>
    </form>

    <div class="mt-4 flex flex-col gap-2 text-sm text-center text-ink-muted">
        @unless($platform ?? false)
            <a class="text-accent hover:underline" href="{{ route('auth.password.request.show') }}">{{ __('identity::auth.login.forgot') }}</a>
            <a class="text-accent hover:underline" href="{{ route('auth.otp.request.show') }}">{{ __('identity::auth.login.first_time') }}</a>
        @endunless
    </div>
@endcomponent