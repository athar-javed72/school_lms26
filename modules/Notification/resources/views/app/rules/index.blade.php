@php
    use Modules\Notification\Enums\NotificationChannel;
    use Modules\Notification\Support\EventLabels;

    $checkboxClass = 'size-5 rounded border-border-strong text-primary focus-visible:outline-2 focus-visible:outline-focus disabled:opacity-55';
@endphp

@component('layouts.app', ['title' => __('notification::screens.rules.title')])
    <x-ui.page-header :title="__('notification::screens.rules.title')" :subtitle="__('notification::screens.rules.subtitle')" />

    <x-ui.alert tone="info" class="mt-4">
        {{ __('notification::screens.rules.critical_note') }}
    </x-ui.alert>

    <div class="mt-4 space-y-8">
        @foreach ($groups as $module => $events)
            <section aria-labelledby="rules-{{ $module }}" class="space-y-3">
                <h2 id="rules-{{ $module }}" class="text-base font-semibold text-ink">{{ EventLabels::group($module) }}</h2>

                @foreach ($events as $eventKey => $entry)
                    @php
                        $definition = $entry['definition'];
                        $rule = $entry['rule'];
                        $anchor = 'rule-'.str_replace('.', '-', $eventKey);
                        $editable = $canUpdate && $definition->recipientResolverKeys !== [];
                    @endphp
                    <x-ui.card :id="$anchor" padding="compact">
                        <form method="post" action="{{ route('app.notification.rules.update', $eventKey) }}" class="space-y-4">
                            @csrf
                            @method('PUT')

                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-semibold text-ink">{{ EventLabels::event($eventKey) }}</h3>
                                    <p class="font-mono text-xs text-ink-muted" dir="ltr">{{ $eventKey }}</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($rule['critical'])
                                        <x-ui.badge tone="warning">{{ __('notification::screens.common.critical') }}</x-ui.badge>
                                    @endif
                                    <x-ui.badge :tone="$rule['customized'] ? 'primary' : 'neutral'">
                                        {{ $rule['customized'] ? __('notification::screens.rules.customized') : __('notification::screens.rules.default') }}
                                    </x-ui.badge>
                                </div>
                            </div>

                            @if ($definition->recipientResolverKeys === [])
                                <p class="text-sm text-ink-muted">{{ __('notification::screens.rules.per_send_note') }}</p>
                            @else
                                <div class="grid gap-4 md:grid-cols-3">
                                    <fieldset class="space-y-2">
                                        <legend class="text-sm font-medium text-ink">{{ __('notification::screens.rules.status') }}</legend>
                                        <label class="flex items-center gap-2 text-sm text-ink">
                                            <input type="hidden" name="is_enabled" value="{{ $rule['critical'] ? 1 : 0 }}">
                                            <input
                                                type="checkbox"
                                                name="is_enabled"
                                                value="1"
                                                class="{{ $checkboxClass }}"
                                                @checked($rule['enabled'])
                                                @disabled($rule['critical'] || ! $editable)
                                            >
                                            <span>{{ __('notification::screens.rules.enabled') }}</span>
                                        </label>
                                        @unless ($rule['critical'])
                                            <label class="flex items-center gap-2 text-sm text-ink">
                                                <input type="hidden" name="quiet_hours_exempt" value="0">
                                                <input
                                                    type="checkbox"
                                                    name="quiet_hours_exempt"
                                                    value="1"
                                                    class="{{ $checkboxClass }}"
                                                    @checked($rule['quiet_hours_exempt'])
                                                    @disabled(! $editable)
                                                >
                                                <span>{{ __('notification::screens.rules.quiet_hours_exempt') }}</span>
                                            </label>
                                        @endunless
                                    </fieldset>

                                    <fieldset class="space-y-2">
                                        <legend class="text-sm font-medium text-ink">{{ __('notification::screens.rules.channels') }}</legend>
                                        @foreach ($entry['channels'] as $channelValue)
                                            <label class="flex items-center gap-2 text-sm text-ink">
                                                <input
                                                    type="checkbox"
                                                    name="channels[]"
                                                    value="{{ $channelValue }}"
                                                    class="{{ $checkboxClass }}"
                                                    @checked(in_array($channelValue, $rule['channels'], true))
                                                    @disabled(! $editable)
                                                >
                                                <span>{{ NotificationChannel::from($channelValue)->label() }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>

                                    <fieldset class="space-y-2">
                                        <legend class="text-sm font-medium text-ink">{{ __('notification::screens.rules.recipients') }}</legend>
                                        @foreach ($entry['candidate_resolvers'] as $resolverKey)
                                            <label class="flex items-center gap-2 text-sm text-ink">
                                                <input
                                                    type="checkbox"
                                                    name="recipients[]"
                                                    value="{{ $resolverKey }}"
                                                    class="{{ $checkboxClass }}"
                                                    @checked(in_array($resolverKey, $entry['selected_resolvers'], true))
                                                    @disabled(! $editable)
                                                >
                                                <span>{{ EventLabels::resolver($resolverKey) }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                </div>

                                @if ($editable)
                                    <div>
                                        <x-ui.button type="submit" size="sm">{{ __('notification::screens.rules.save') }}</x-ui.button>
                                    </div>
                                @endif
                            @endif
                        </form>
                    </x-ui.card>
                @endforeach
            </section>
        @endforeach
    </div>
@endcomponent
