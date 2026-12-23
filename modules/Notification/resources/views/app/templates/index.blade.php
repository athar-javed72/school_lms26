@php
    use Modules\Notification\Enums\NotificationChannel;
    use Modules\Notification\Support\EventLabels;
@endphp

@component('layouts.app', ['title' => __('notification::screens.templates.title')])
    <x-ui.page-header :title="__('notification::screens.templates.title')" :subtitle="__('notification::screens.templates.subtitle')" />

    <div class="mt-4 space-y-6">
        @foreach ($groups as $module => $events)
            <section aria-labelledby="templates-{{ $module }}">
                <h2 id="templates-{{ $module }}" class="mb-2 text-base font-semibold text-ink">{{ EventLabels::group($module) }}</h2>

                <x-ui.table :caption="EventLabels::group($module)">
                    <x-slot:head>
                        <tr>
                            <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.templates.event') }}</th>
                            <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.templates.channels') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($events as $eventKey => $entry)
                        <tr>
                            <td>
                                <span class="block text-sm text-ink">{{ EventLabels::event($eventKey) }}</span>
                                <span class="block font-mono text-xs text-ink-muted" dir="ltr">{{ $eventKey }}</span>
                                @if ($entry['definition']->isCritical)
                                    <x-ui.badge tone="warning" class="mt-1">{{ __('notification::screens.common.critical') }}</x-ui.badge>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($entry['channels'] as $channelValue)
                                        @php
                                            $channel = NotificationChannel::from($channelValue);
                                            $isCustom = in_array($channelValue, $customized[$eventKey] ?? [], true);
                                        @endphp
                                        @can('update', \Modules\Notification\Models\NotificationTemplate::class)
                                            <a
                                                href="{{ route('app.notification.templates.edit', ['event' => $eventKey, 'channel' => $channelValue]) }}"
                                                class="inline-flex items-center gap-2 rounded-md border border-border px-2.5 py-1 text-sm text-ink hover:border-border-strong hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-focus"
                                            >
                                                <x-ui.icon name="file-pen" size="size-4" />
                                                <span>{{ $channel->label() }}</span>
                                                <x-ui.badge :tone="$isCustom ? 'primary' : 'neutral'">
                                                    {{ $isCustom ? __('notification::screens.templates.customized') : __('notification::screens.templates.default') }}
                                                </x-ui.badge>
                                            </a>
                                        @else
                                            <span class="inline-flex items-center gap-2 rounded-md border border-border px-2.5 py-1 text-sm text-ink">
                                                <span>{{ $channel->label() }}</span>
                                                <x-ui.badge :tone="$isCustom ? 'primary' : 'neutral'">
                                                    {{ $isCustom ? __('notification::screens.templates.customized') : __('notification::screens.templates.default') }}
                                                </x-ui.badge>
                                            </span>
                                        @endcan
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </section>
        @endforeach
    </div>
@endcomponent
