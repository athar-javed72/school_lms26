@component('layouts.app', ['title' => __('settings::screens.branding.title')])
    <x-ui.page-header :title="__('settings::screens.branding.title')" />

    @if ($scale->hueWarning)
        <x-ui.alert tone="warning">{{ __('settings::screens.branding.hue_warning') }}</x-ui.alert>
    @endif

    <form method="post" action="{{ route('app.settings.branding.update') }}" enctype="multipart/form-data" class="mt-4 grid max-w-3xl gap-4">
        @csrf
        @method('PUT')
        <x-ui.field :label="__('settings::screens.branding.color')" for="brand_color" required>
            <x-ui.input id="brand_color" name="brand_color" :value="old('brand_color', $color)" required />
        </x-ui.field>
        <x-ui.field :label="__('settings::screens.branding.logo')" for="logo" :help="__('settings::screens.branding.logo_hint')">
            <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
        </x-ui.field>
        <x-ui.field :label="__('settings::screens.reason')" for="reason">
            <x-ui.input id="reason" name="reason" :value="old('reason')" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('settings::screens.save') }}</x-ui.button>
    </form>

    <section class="mt-8 grid gap-4">
        <h2 class="text-base font-medium text-ink">{{ __('settings::screens.branding.gates') }}</h2>
        <ul class="grid gap-2 text-sm">
            @foreach (['g1', 'g2', 'g3', 'g4'] as $gate)
                <li class="flex items-center justify-between gap-3 rounded-md border border-border bg-surface px-3 py-2">
                    <span>{{ __('settings::screens.branding.'.$gate) }}</span>
                    <bdi dir="ltr">{{ number_format((float) ($scale->gates[$gate] ?? 0), 2) }}</bdi>
                </li>
            @endforeach
        </ul>

        <div class="overflow-hidden rounded-lg border border-border">
            <div class="flex h-14 items-center bg-nav-bg px-4 text-nav-ink">
                <span class="text-sm">{{ __('settings::screens.branding.preview_bar') }}</span>
                <span class="ms-auto h-2 w-16 rounded-full" style="background: {{ $scale->step(400) }}"></span>
            </div>
        </div>
        <div class="rounded-lg border border-border bg-surface p-4">
            <div class="mb-3 h-2 w-full" style="background: {{ $scale->step(600) }}"></div>
            <p class="text-sm font-medium">{{ __('settings::screens.branding.preview_sign_in') }}</p>
        </div>
        <div class="rounded-lg border border-border p-4 text-ink-inverse" style="background: {{ $scale->step(600) }}">
            <p class="text-sm">{{ __('settings::screens.branding.preview_voucher') }}</p>
        </div>
        <div class="max-w-sm rounded-lg border border-border bg-surface p-3">
            <div class="mb-2 h-3 w-full" style="background: {{ $scale->step(600) }}"></div>
            <p class="text-sm">{{ __('settings::screens.branding.preview_card') }}</p>
        </div>
    </section>
@endcomponent
