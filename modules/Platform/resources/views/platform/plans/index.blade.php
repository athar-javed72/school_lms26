@component('layouts.platform', ['title' => __('platform::screens.plans.title')])
    <x-ui.page-header :title="__('platform::screens.plans.title')" />
    @if ($plans->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.plans.empty') }}</p>
    @else
        <ul class="space-y-2 text-sm">
            @foreach ($plans as $plan)
                <li>
                    <a class="text-primary-text" href="{{ route('platform.platform.plans.edit', $plan) }}">{{ $plan->name }}</a>
                    — {{ $plan->max_branches === null ? __('platform::screens.plans.unlimited') : $plan->max_branches }}
                </li>
            @endforeach
        </ul>
    @endif
@endcomponent
