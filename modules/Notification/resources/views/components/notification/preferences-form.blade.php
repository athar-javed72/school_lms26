@props([
    'groups' => [],
    'hasMutable' => false,
    'optOuts' => [],
    'portal' => 'app',
])

<x-ui.page-header :title="__('notification::screens.preferences.title')" :subtitle="__('notification::screens.preferences.subtitle')">
    <x-slot:actions>
        <x-ui.button variant="secondary" icon="bell" :href="route($portal.'.notification.notifications.index')">
            {{ __('notification::screens.preferences.back_to_centre') }}
        </x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

{{ $slot }}

<x-ui.alert tone="info" class="mt-4">
    {{ __('notification::screens.preferences.critical_note') }}
</x-ui.alert>

@if ($groups === [])
    <div class="mt-4">
        <x-ui.empty-state icon="bell" :title="__('notification::screens.preferences.empty')" />
    </div>
@else
    <form method="post" action="{{ route($portal.'.notification.preferences.update') }}" class="mt-4 space-y-6">
        @csrf
        @method('PUT')

        @foreach ($groups as $module => $entries)
            <section aria-labelledby="pref-group-{{ $module }}" class="space-y-2">
                <h2 id="pref-group-{{ $module }}" class="text-base font-semibold text-ink">
                    {{ \Modules\Notification\Support\EventLabels::group($module) }}
                </h2>

                <x-ui.table :caption="\Modules\Notification\Support\EventLabels::group($module)">
                    <x-slot:head>
                        <tr>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('notification::screens.preferences.event') }}</th>
                            @foreach (\Modules\Notification\Enums\NotificationChannel::supported() as $channel)
                                <th scope="col" class="px-3 py-2 text-center">{{ $channel->label() }}</th>
                            @endforeach
                        </tr>
                    </x-slot:head>
                    @foreach ($entries as $eventKey => $entry)
                        <tr>
                            <th scope="row" class="px-3 py-2 text-start font-normal">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm text-ink">{{ \Modules\Notification\Support\EventLabels::event($eventKey) }}</span>
                                    @if ($entry['critical'])
                                        <x-ui.badge tone="warning">{{ __('notification::screens.common.critical') }}</x-ui.badge>
                                    @endif
                                </div>
                            </th>
                            @foreach (\Modules\Notification\Enums\NotificationChannel::supported() as $channel)
                                <td class="px-3 py-2 text-center">
                                    @if (in_array($channel->value, $entry['channels'], true))
                                        @php
                                            $fieldId = 'pref_'.md5($eventKey.'_'.$channel->value);
                                            $isLocked = $entry['critical'];
                                            $isOn = $isLocked || ! in_array($channel->value, $optOuts[$eventKey] ?? [], true);
                                        @endphp
                                        @unless ($isLocked)
                                            <input type="hidden" name="channels[{{ $eventKey }}][{{ $channel->value }}]" value="0">
                                        @endunless
                                        <input
                                            type="checkbox"
                                            id="{{ $fieldId }}"
                                            @unless ($isLocked) name="channels[{{ $eventKey }}][{{ $channel->value }}]" value="1" @endunless
                                            class="size-5 rounded border-border-strong text-primary focus-visible:outline-2 focus-visible:outline-focus disabled:opacity-55"
                                            @checked($isOn)
                                            @disabled($isLocked)
                                        >
                                        <label for="{{ $fieldId }}" class="sr-only">
                                            {{ \Modules\Notification\Support\EventLabels::event($eventKey) }} — {{ $channel->label() }}@if ($isLocked) ({{ __('notification::screens.preferences.locked_on') }})@endif
                                        </label>
                                    @else
                                        <span class="text-ink-subtle" aria-label="{{ __('notification::screens.preferences.not_sent') }}">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </x-ui.table>
            </section>
        @endforeach

        @if ($hasMutable)
            <x-ui.button type="submit">{{ __('notification::screens.preferences.save') }}</x-ui.button>
        @endif
    </form>
@endif
