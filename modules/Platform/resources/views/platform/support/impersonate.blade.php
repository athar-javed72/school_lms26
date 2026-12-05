@component('layouts.platform', ['title' => __('platform::screens.support.impersonate')])
    <x-ui.page-header :title="__('platform::screens.support.impersonate')" />
    @if ($grants->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.support.empty') }}</p>
    @else
        <ul class="space-y-3 text-sm">
            @foreach ($grants as $grant)
                <li class="flex items-center justify-between gap-3">
                    <span>{{ $grant->status->label() }} — {{ $grant->reason }}</span>
                    @if ($grant->isActive())
                        <form method="post" action="{{ route('platform.platform.support_access.impersonate.start', $grant) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm">{{ __('platform::screens.support.start') }}</x-ui.button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endcomponent
