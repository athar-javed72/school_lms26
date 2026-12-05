@component('layouts.platform', ['title' => __('platform::screens.support.title')])
    <x-ui.page-header :title="__('platform::screens.support.title')">
        <x-slot:actions>
            <x-ui.button :href="route('platform.platform.support_access.create')">{{ __('platform::screens.support.request') }}</x-ui.button>
            <x-ui.button :href="route('platform.platform.support_access.impersonate')" variant="secondary">{{ __('platform::screens.support.impersonate') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>
    @if ($grants->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.support.empty') }}</p>
    @else
        <ul class="space-y-2 text-sm">
            @foreach ($grants as $grant)
                <li>{{ $grant->status->label() }} — {{ $grant->reason }}</li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $grants->links() }}</div>
    @endif
@endcomponent
