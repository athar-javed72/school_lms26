@php
    $routePrefix = $portal.'.identity';
    $steps = [
        __('identity::screens.two_factor.step_enable'),
        __('identity::screens.two_factor.step_confirm'),
        __('identity::screens.two_factor.step_recovery'),
    ];
@endphp
@component('layouts.app', ['title' => __('identity::screens.two_factor.title')])
    <x-ui.page-header :title="__('identity::screens.two_factor.title')" />

    @unless($user->two_factor_confirmed_at)
        <x-ui.alert tone="warning" class="mb-4">{{ __('identity::screens.two_factor.required_banner') }}</x-ui.alert>
    @endunless

    <x-ui.stepper :steps="$steps" :current="$step" />

    @if ($step === 1)
        <p class="text-sm text-ink-muted">{{ __('identity::screens.two_factor.step1_help') }}</p>
        <form method="post" action="{{ route($routePrefix.'.two_factor.enable') }}" class="mt-4">
            @csrf
            <x-ui.button type="submit" variant="primary">{{ __('identity::screens.two_factor.generate') }}</x-ui.button>
        </form>
    @elseif ($step === 2 && $qr)
        <div class="flex flex-col items-center gap-4">
            <img
                src="data:image/svg+xml;base64,{{ base64_encode($qr) }}"
                alt="{{ __('identity::screens.two_factor.qr_alt') }}"
                class="h-48 w-48 bg-surface"
                width="192"
                height="192"
            />
            <p class="text-xs text-ink-muted font-mono" dir="ltr">{{ $secret }}</p>
        </div>
        <form method="post" action="{{ route($routePrefix.'.two_factor.confirm') }}" class="mt-6 max-w-sm space-y-4">
            @csrf
            <x-ui.field :label="__('identity::screens.two_factor.code')" for="code" required>
                <x-ui.input name="code" id="code" inputmode="numeric" required />
            </x-ui.field>
            <x-ui.button type="submit" variant="primary">{{ __('identity::screens.two_factor.confirm') }}</x-ui.button>
        </form>
    @elseif ($step === 3)
        <p class="text-sm text-ink-muted">{{ __('identity::screens.two_factor.recovery_help') }}</p>
        <ul class="mt-4 space-y-1 font-mono text-sm" dir="ltr">
            @foreach ($recoveryCodes as $code)
                <li>{{ $code }}</li>
            @endforeach
        </ul>
        <form method="post" action="{{ route($routePrefix.'.two_factor.recovery') }}" class="mt-4">
            @csrf
            <x-ui.button type="submit" variant="secondary">{{ __('identity::screens.two_factor.download') }}</x-ui.button>
        </form>
    @endif
@endcomponent