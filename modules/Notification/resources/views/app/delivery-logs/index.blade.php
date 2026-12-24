@php
    use Modules\Notification\Support\EventLabels;

    $timezone = \Modules\Core\Tenancy\Tenancy::current()->timezone ?? 'Asia/Karachi';
    $selectClass = 'h-11 md:h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-base md:text-sm text-ink';
    $hasFilters = collect($filters)->filter(static fn ($value): bool => is_string($value) && $value !== '')->isNotEmpty();
@endphp

@component('layouts.app', ['title' => __('notification::screens.delivery_logs.title')])
    <x-ui.page-header :title="__('notification::screens.delivery_logs.title')" :subtitle="__('notification::screens.delivery_logs.subtitle')" />

    <form method="get" action="{{ route('app.notification.delivery_logs.index') }}" class="mt-4 grid gap-3 rounded-lg border border-border bg-surface p-4 sm:grid-cols-2 lg:grid-cols-6" role="search">
        <x-ui.field :label="__('notification::screens.delivery_logs.recipient')" for="filter_recipient" class="lg:col-span-2">
            <x-ui.input id="filter_recipient" name="recipient" :value="$filters['recipient'] ?? ''" dir="ltr" :placeholder="__('notification::screens.delivery_logs.recipient_placeholder')" />
        </x-ui.field>

        <x-ui.field :label="__('notification::screens.delivery_logs.event')" for="filter_event">
            <select id="filter_event" name="event" class="{{ $selectClass }}">
                <option value="">{{ __('notification::screens.common.all') }}</option>
                @foreach ($events as $eventKey)
                    <option value="{{ $eventKey }}" @selected(($filters['event'] ?? '') === $eventKey)>{{ EventLabels::event($eventKey) }}</option>
                @endforeach
            </select>
        </x-ui.field>

        <x-ui.field :label="__('notification::screens.delivery_logs.channel')" for="filter_channel">
            <select id="filter_channel" name="channel" class="{{ $selectClass }}">
                <option value="">{{ __('notification::screens.common.all') }}</option>
                @foreach ($channels as $channel)
                    <option value="{{ $channel->value }}" @selected(($filters['channel'] ?? '') === $channel->value)>{{ $channel->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>

        <x-ui.field :label="__('notification::screens.delivery_logs.status')" for="filter_status">
            <select id="filter_status" name="status" class="{{ $selectClass }}">
                <option value="">{{ __('notification::screens.common.all') }}</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>

        <div class="grid grid-cols-2 gap-3 sm:col-span-2 lg:col-span-1 lg:grid-cols-1">
            <x-ui.field :label="__('notification::screens.delivery_logs.from')" for="filter_from">
                <x-ui.input id="filter_from" name="from" type="date" :value="$from" />
            </x-ui.field>
            <x-ui.field :label="__('notification::screens.delivery_logs.to')" for="filter_to">
                <x-ui.input id="filter_to" name="to" type="date" :value="$to" />
            </x-ui.field>
        </div>

        <div class="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-6">
            <x-ui.button type="submit" icon="filter">{{ __('notification::screens.common.apply_filters') }}</x-ui.button>
            @if ($hasFilters)
                <x-ui.button variant="ghost" :href="route('app.notification.delivery_logs.index')">{{ __('notification::screens.common.clear_filters') }}</x-ui.button>
            @endif
        </div>
    </form>

    <div class="mt-4">
        @if ($dispatches->isEmpty())
            <x-ui.empty-state :variant="$hasFilters ? 'filtered' : 'empty'" icon="table" :title="$hasFilters ? null : __('notification::screens.delivery_logs.empty')" />
        @else
            <x-ui.table density="compact" :caption="__('notification::screens.delivery_logs.title')">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.time') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.event') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.recipient') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.channel') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.status') }}</th>
                        <th scope="col" class="px-4 py-2 text-end"><span class="sr-only">{{ __('notification::screens.common.actions') }}</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($dispatches as $dispatch)
                    <tr>
                        <td class="whitespace-nowrap"><x-ui.date :value="$dispatch->created_at" format="datetime" :timezone="$timezone" /></td>
                        <td>{{ EventLabels::event($dispatch->event_key) }}</td>
                        <td>
                            @if ($dispatch->recipient_type === 'user' && isset($recipientNames[$dispatch->recipient_id]))
                                <span class="block text-ink">{{ $recipientNames[$dispatch->recipient_id] }}</span>
                            @endif
                            <span class="block font-mono text-xs text-ink-muted" dir="ltr">{{ $dispatch->recipient_address }}</span>
                        </td>
                        <td>{{ $dispatch->channel->label() }}</td>
                        <td><x-notification.status :status="$dispatch->status" /></td>
                        <td class="text-end">
                            <x-ui.button size="sm" variant="ghost" icon="eye" :href="route('app.notification.delivery_logs.show', $dispatch->id)">
                                {{ __('notification::screens.common.view') }}
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>

            <div class="mt-4">{{ $dispatches->links() }}</div>
        @endif
    </div>
@endcomponent
