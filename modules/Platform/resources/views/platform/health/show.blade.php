@component('layouts.platform', ['title' => __('platform::screens.health.title')])
    <x-ui.page-header :title="__('platform::screens.health.title')" />
    <section class="mb-6">
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.queues') }}</h2>
        @if ($queues === null)
            <p class="text-sm text-ink-muted">{{ __('platform::screens.health.unavailable') }}</p>
        @else
            <ul class="text-sm">
                @foreach ($queues as $queue)
                    <li>{{ $queue['name'] }} — {{ __('platform::screens.health.size') }} {{ $queue['size'] }}</li>
                @endforeach
            </ul>
        @endif
    </section>
    <section class="mb-6">
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.gotenberg') }}</h2>
        <p class="text-sm">{{ $gotenberg === 'ok' ? __('platform::screens.health.available') : __('platform::screens.health.unavailable') }}</p>
    </section>
    <section class="mb-6">
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.webhooks') }}</h2>
        <p class="text-sm">{{ $webhook_failures }}</p>
    </section>
    <section>
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.failed') }}</h2>
        @if ($failed_jobs === [])
            <p class="text-sm text-ink-muted">{{ __('platform::screens.health.empty_failed') }}</p>
        @else
            <ul class="space-y-2 text-sm">
                @foreach ($failed_jobs as $job)
                    <li class="flex items-center gap-2">
                        <span>{{ $job['queue'] }}</span>
                        <form method="post" action="{{ route('platform.platform.health.retry', $job['uuid']) }}">@csrf<x-ui.button type="submit" size="sm" variant="secondary">{{ __('platform::screens.health.retry') }}</x-ui.button></form>
                        <form method="post" action="{{ route('platform.platform.health.discard', $job['uuid']) }}">@csrf<x-ui.button type="submit" size="sm" variant="danger">{{ __('platform::screens.health.discard') }}</x-ui.button></form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endcomponent
