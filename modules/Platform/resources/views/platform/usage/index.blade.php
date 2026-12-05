@component('layouts.platform', ['title' => __('platform::screens.usage.title')])
    <x-ui.page-header :title="__('platform::screens.usage.title')" />
    @if ($counters->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.usage.empty') }}</p>
    @else
        <table class="w-full text-sm">
            <thead>
                <tr>
                    <th class="py-2 text-start">{{ __('platform::screens.usage.date') }}</th>
                    <th class="py-2 text-start">{{ __('platform::screens.usage.metric') }}</th>
                    <th class="py-2 text-start">{{ __('platform::screens.usage.value') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($counters as $counter)
                    <tr>
                        <td class="py-2">{{ $counter->counter_date }}</td>
                        <td class="py-2">{{ $counter->metric }}</td>
                        <td class="py-2">{{ $counter->value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endcomponent
